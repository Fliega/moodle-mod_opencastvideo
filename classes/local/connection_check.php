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

namespace mod_opencastvideo\local;

use mod_opencastvideo\opencast\api_client;
use mod_opencastvideo\opencast\api_exception;
use mod_opencastvideo\opencast\config;
use mod_opencastvideo\opencast\episode_parser;
use mod_opencastvideo\opencast\url_signer;

/**
 * Tries the connection to Opencast step by step, for administrators.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection_check {
    /** Works. */
    public const OK = 'success';
    /** Works, with something to know. */
    public const WARNING = 'warning';
    /** Does not work, or is not safe. */
    public const ERROR = 'danger';

    /** @var array[] */
    private array $results = [];

    /**
     * Check with the parts of the site.
     *
     * @param api_client $client
     * @param config $config
     * @param url_signer $signer
     */
    public function __construct(
        /** @var api_client */
        private readonly api_client $client,
        /** @var config */
        private readonly config $config,
        /** @var url_signer */
        private readonly url_signer $signer
    ) {
    }

    /**
     * Notes a result.
     *
     * @param string $status
     * @param string $key
     * @param string|array|null $data
     * @param string $detail Technical reason
     */
    private function add(string $status, string $key, string|array|null $data = null, string $detail = ''): void {
        $this->results[] = [
            'status' => $status,
            'icon' => [self::OK => 'circle-check', self::WARNING => 'triangle-exclamation', self::ERROR => 'circle-xmark'][$status],
            'text' => get_string("check_$key", 'mod_opencastvideo', $data),
            'detail' => $detail,
        ];
    }

    /**
     * Runs all checks.
     *
     * @return array[] With status, icon, text and detail
     */
    public function run(): array {
        $this->results = [];
        if (!$this->client->is_configured()) {
            $this->add(self::ERROR, 'notconfigured');
            return $this->results;
        }
        if (!str_starts_with(strtolower($this->config->url), 'https://')) {
            $this->add(self::WARNING, 'nohttps');
        }
        try {
            $this->add(self::OK, 'reached', $this->client->get_version());
            $this->account();
            $this->protection();
            $this->workflows();
        } catch (api_exception $e) {
            $key = $e->status === 401 ? 'login' : 'failed';
            $this->add(self::ERROR, $key, (new \lang_string($e->errorcode, $e->module))->out(), (string) $e->debuginfo);
        }
        return $this->results;
    }

    /**
     * Looks at the account and its rights.
     */
    private function account(): void {
        $account = $this->client->get_account();
        $roles = $this->client->get_roles();
        $name = (string) ($account['username'] ?? '');
        if ($name === '' || $name === 'anonymous') {
            $this->add(self::ERROR, 'login');
            return;
        }
        $this->add(self::OK, 'account', $name);
        $wanted = ['ROLE_API', 'ROLE_API_EVENTS_VIEW', 'ROLE_API_SERIES_VIEW'];
        $missing = in_array('ROLE_ADMIN', $roles, true) ? [] : array_diff($wanted, $roles);
        if ($missing) {
            $this->add(self::WARNING, 'roles', implode(', ', $missing));
        }
    }

    /**
     * Tries whether a file can be opened by everybody who knows its address.
     */
    private function protection(): void {
        $url = $this->sample();
        if ($url === '') {
            $this->add(self::WARNING, 'nosample');
            return;
        }
        $plain = strtok($url, '?');
        $open = $this->status($plain);
        if ($open >= 200 && $open < 300) {
            // This is the one fault nobody notices, because everything seems to work.
            $this->add(self::ERROR, 'unprotected', null, $plain);
            return;
        }
        $signed = $this->status($this->signer->sign($url, ''));
        if ($signed >= 200 && $signed < 300) {
            $this->add(self::OK, 'protected');
        } else if ($this->signer->sign($url, '') === $url) {
            $this->add(self::ERROR, 'needskey', null, $plain);
        } else {
            $this->add(self::ERROR, 'refused', (string) $signed, $plain);
        }
    }

    /**
     * Address of a published video.
     *
     * @return string
     */
    private function sample(): string {
        foreach (array_slice($this->client->search_events('', 10), 0, 10) as $event) {
            $episode = episode_parser::parse($this->client->get_event((string) $event['identifier']));
            foreach ($episode['streams'] as $stream) {
                $file = $stream['mp4'][0] ?? $stream['hls'][0] ?? null;
                if ($file) {
                    return $file['url'];
                }
            }
        }
        return '';
    }

    /**
     * Asks for the first bytes of a file without a login.
     *
     * @param string $url
     * @return int Status, 0 if there is no answer
     */
    private function status(string $url): int {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->get($url, [], ['CURLOPT_RANGE' => '0-99', 'CURLOPT_TIMEOUT' => 10, 'CURLOPT_FOLLOWLOCATION' => false]);
        return $curl->get_errno() ? 0 : (int) ($curl->get_info()['http_code'] ?? 0);
    }

    /**
     * Looks for the workflows of the settings.
     */
    private function workflows(): void {
        $known = $this->client->get_workflows();
        $join = trim((string) get_config('mod_opencastvideo', 'joinworkflow'));
        $wanted = array_filter([...array_keys(uploads::workflows()), $join], 'strlen');
        $missing = array_diff($wanted, array_keys($known));
        if ($missing) {
            $this->add(self::ERROR, 'noworkflow', implode(', ', $missing));
        } else {
            $this->add(self::OK, 'workflows', implode(', ', $wanted));
        }
        if ($join === '') {
            $this->add(self::WARNING, 'nojoin');
        }
    }
}
