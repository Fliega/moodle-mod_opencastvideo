<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace mod_opencastvideo\opencast;

/**
 * Requests to the External API and the Ingest API of Opencast.
 *
 * All requests are sent by the server with one service account. The browser never sees its name or password.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_client {
    /** Version of the External API that is asked for. */
    private const ACCEPT = 'Accept: application/v1.8.0+json';
    /** Largest answer that is read, in bytes. */
    private const MAX_ANSWER = 20971520;
    /** Seconds until a transfer of a large file is given up. */
    private const UPLOAD_TIMEOUT = 6 * HOURSECS;

    /**
     * Client with the settings of the site.
     *
     * @param config $config
     */
    public function __construct(
        /** @var config */
        protected readonly config $config
    ) {
    }

    /**
     * Whether the site has a connection.
     *
     * @return bool
     */
    public function is_configured(): bool {
        return $this->config->is_complete();
    }

    /**
     * Sends a request.
     *
     * @param string $method GET or POST
     * @param string $path With a slash at the start
     * @param array $params Query for GET, fields for POST
     * @param int $timeout Seconds, 0 for the setting of the site
     * @return string Body of the answer
     */
    protected function request(string $method, string $path, array $params = [], int $timeout = 0): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        if (!$this->is_configured()) {
            throw new \moodle_exception('error_notconfigured', 'mod_opencastvideo');
        }
        $curl = new \curl();
        // Opencast answers with an HTTP digest challenge if this header is there. Basic is sent over the configured https.
        // The ingest service speaks XML and refuses requests that want JSON.
        $curl->setHeader([str_starts_with($path, '/api/') ? self::ACCEPT : 'Accept: */*', 'Expect:']);
        $options = [
            'CURLOPT_USERPWD' => $this->config->username . ':' . $this->config->password,
            'CURLOPT_HTTPAUTH' => CURLAUTH_BASIC,
            // Moodle does not check certificates by itself, and this request carries a password.
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_TIMEOUT' => $timeout ?: $this->config->timeout,
            'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_NOPROGRESS' => false,
            // The newer CURLOPT_XFERINFOFUNCTION needs PHP 8.2.
            'CURLOPT_PROGRESSFUNCTION' => static fn($handle, $size, $loaded): int => $loaded > self::MAX_ANSWER ? 1 : 0,
        ];
        $url = $this->config->url . $path;
        $body = $method === 'POST' ? $curl->post($url, $params, $options) : $curl->get($url, $params, $options);
        $status = $curl->get_errno() ? 0 : (int) ($curl->get_info()['http_code'] ?? 0);
        if ($status < 200 || $status > 299) {
            // The body can hold internal paths of the server, so only its start is kept for administrators.
            $reason = $curl->get_errno() ? (string) $curl->error : \core_text::substr(strip_tags((string) $body), 0, 300);
            throw new api_exception($status, "$method $path: $status $reason");
        }
        return (string) $body;
    }

    /**
     * Sends a request and decodes the answer.
     *
     * @param string $method
     * @param string $path
     * @param array $params
     * @return array
     */
    protected function json(string $method, string $path, array $params = []): array {
        $data = json_decode($this->request($method, $path, $params), true);
        if (!is_array($data)) {
            throw new api_exception(502, "$path: the answer is not JSON");
        }
        return $data;
    }

    /**
     * Id as one part of an address.
     *
     * @param string $id
     * @return string
     */
    private static function part(string $id): string {
        if ($id === '' || \core_text::strlen($id) > 128 || preg_match('/[\x00-\x20\/\\\\]|^\.+$/', $id)) {
            throw new api_exception(404, 'This is not an id');
        }
        return rawurlencode($id);
    }

    /**
     * One video with everything that was published.
     *
     * @param string $eventid
     * @return array
     */
    public function get_event(string $eventid): array {
        return $this->json('GET', '/api/events/' . self::part($eventid), [
            'withpublications' => 'true',
            'withacl' => 'false',
            'sign' => $this->config->signing === config::SIGN_API ? 'true' : 'false',
        ]);
    }

    /**
     * Videos of a series, newest first.
     *
     * @param string $seriesid
     * @param int $limit
     * @return array[]
     */
    public function get_series_events(string $seriesid, int $limit = 200): array {
        self::part($seriesid);
        return $this->json('GET', '/api/events', [
            'filter' => 'is_part_of:' . self::filter_value($seriesid),
            'sort' => 'start_date:DESC',
            'limit' => $limit,
            'withpublications' => 'true',
            'sign' => $this->config->signing === config::SIGN_API ? 'true' : 'false',
        ]);
    }

    /**
     * Searches videos.
     *
     * @param string $query Empty for the newest
     * @param int $limit
     * @return array[]
     */
    public function search_events(string $query, int $limit = 25): array {
        $params = ['sort' => 'start_date:DESC', 'limit' => $limit];
        if ($query !== '') {
            $params['filter'] = 'textFilter:' . self::filter_value($query);
        }
        return $this->json('GET', '/api/events', $params);
    }

    /**
     * One series.
     *
     * @param string $seriesid
     * @return array
     */
    public function get_series(string $seriesid): array {
        return $this->json('GET', '/api/series/' . self::part($seriesid));
    }

    /**
     * Roles that may use a series.
     *
     * @param string $seriesid
     * @return array[] With role, action and allow
     */
    public function get_series_acl(string $seriesid): array {
        return $this->json('GET', '/api/series/' . self::part($seriesid) . '/acl');
    }

    /**
     * Searches series.
     *
     * @param string $query Empty for all
     * @param int $limit
     * @return array[]
     */
    public function search_series(string $query, int $limit = 25): array {
        $params = ['sort' => 'title:ASC', 'limit' => $limit];
        if ($query !== '') {
            $params['filter'] = 'textFilter:' . self::filter_value($query);
        }
        return $this->json('GET', '/api/series', $params);
    }

    /**
     * Creates a series.
     *
     * @param string $title
     * @param array[] $acl
     * @return string Id
     */
    public function create_series(string $title, array $acl): string {
        $answer = $this->json('POST', '/api/series', [
            'metadata' => json_encode([['flavor' => 'dublincore/series', 'fields' => [['id' => 'title', 'value' => $title]]]]),
            'acl' => json_encode($acl),
        ]);
        return (string) ($answer['identifier'] ?? throw new api_exception(502, 'The new series has no id'));
    }

    /**
     * Workflows for uploads.
     *
     * @return string[] Titles by id
     */
    public function get_workflows(): array {
        $list = [];
        foreach ($this->json('GET', '/api/workflow-definitions', ['filter' => 'tag:upload', 'limit' => 200]) as $workflow) {
            $list[(string) $workflow['identifier']] = (string) ($workflow['title'] ?? $workflow['identifier']);
        }
        return $list;
    }

    /**
     * Starts a workflow for a video.
     *
     * @param string $eventid
     * @param string $workflow
     */
    public function start_workflow(string $eventid, string $workflow): void {
        $this->request('POST', '/api/workflows', [
            'event_identifier' => $eventid,
            'workflow_definition_identifier' => $workflow,
        ]);
    }

    /**
     * Account of the connection.
     *
     * @return array With name and username
     */
    public function get_account(): array {
        return $this->json('GET', '/api/info/me');
    }

    /**
     * Roles of the account.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return $this->json('GET', '/api/info/me/roles');
    }

    /**
     * Version of the External API.
     *
     * @return string
     */
    public function get_version(): string {
        return (string) ($this->json('GET', '/api/version')['default'] ?? '');
    }

    /**
     * Creates an empty media package.
     *
     * @return string XML
     */
    public function ingest_create(): string {
        return $this->request('GET', '/ingest/createMediaPackage');
    }

    /**
     * Adds a file to a media package.
     *
     * @param string $package XML
     * @param string $flavor
     * @param string $path Of a file on this server
     * @param string $filename
     * @param string $tags
     * @return string XML
     */
    public function ingest_track(string $package, string $flavor, string $path, string $filename, string $tags = ''): string {
        // The file has to be the last field: Opencast stops reading there.
        return $this->request('POST', '/ingest/addTrack', [
            'flavor' => $flavor,
            'tags' => $tags,
            'mediaPackage' => $package,
            'BODY' => new \CURLFile($path, 'application/octet-stream', $filename),
        ], self::UPLOAD_TIMEOUT);
    }

    /**
     * Adds the title and other data.
     *
     * @param string $package XML
     * @param string $dublincore XML
     * @return string XML
     */
    public function ingest_catalog(string $package, string $dublincore): string {
        return $this->request('POST', '/ingest/addDCCatalog', [
            'mediaPackage' => $package,
            'dublinCore' => $dublincore,
            'flavor' => 'dublincore/episode',
        ]);
    }

    /**
     * Starts the processing of a media package.
     *
     * @param string $package XML
     * @param string $workflow
     * @param array $options Of the workflow
     */
    public function ingest_start(string $package, string $workflow, array $options = []): void {
        $this->request('POST', '/ingest/ingest/' . self::part($workflow), ['mediaPackage' => $package] + $options, 5 * MINSECS);
    }

    /**
     * Reads a file that Opencast has published, such as captions or an image of a slide.
     *
     * @param string $url Signed
     * @param int $limit Bytes
     * @return string
     */
    public function download(string $url, int $limit = 5242880): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $options = [
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_TIMEOUT' => 30,
            'CURLOPT_MAXREDIRS' => 3,
            // Files can come from a server of their own, and their signed addresses open a protected recording.
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
            'CURLOPT_NOPROGRESS' => false,
            // The newer CURLOPT_XFERINFOFUNCTION needs PHP 8.2.
            'CURLOPT_PROGRESSFUNCTION' => static fn($handle, $size, $loaded): int => $loaded > $limit ? 1 : 0,
        ];
        if ($this->is_own_address($url)) {
            // Files that are not signed still need the account. A login is never sent to another server.
            $options += [
                'CURLOPT_USERPWD' => $this->config->username . ':' . $this->config->password,
                'CURLOPT_HTTPAUTH' => CURLAUTH_BASIC,
                'CURLOPT_FOLLOWLOCATION' => false,
            ];
        }
        $body = $curl->get($url, [], $options);
        $status = $curl->get_errno() ? 0 : (int) ($curl->get_info()['http_code'] ?? 0);
        if ($status !== 200) {
            throw new api_exception($status, 'File ' . strtok($url, '?') . ": $status " . $curl->error);
        }
        return (string) $body;
    }

    /**
     * Whether an address belongs to the configured server.
     *
     * @param string $url
     * @return bool
     */
    private function is_own_address(string $url): bool {
        $parts = static function (string $address): array {
            $data = parse_url($address) ?: [];
            $scheme = strtolower($data['scheme'] ?? '');
            return [$scheme, strtolower($data['host'] ?? ''), $data['port'] ?? ($scheme === 'https' ? 443 : 80)];
        };
        return $parts($url) === $parts($this->config->url);
    }

    /**
     * Text without the signs that separate filters.
     *
     * @param string $value
     * @return string
     */
    private static function filter_value(string $value): string {
        return trim(str_replace([',', ':'], ' ', \core_text::substr($value, 0, 128)));
    }
}
