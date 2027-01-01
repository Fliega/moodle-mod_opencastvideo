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

namespace mod_opencastvideo\tests;

/**
 * Answers like an Opencast server with two series and a few short videos.
 *
 * Unit tests ask this class directly, Behat reaches it through tests/fixtures/opencast.php.
 *
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_opencast {
    /** Series the teacher of the tests uses. */
    public const SERIES = 'series-algorithms';
    /** Series of somebody else. */
    public const FOREIGN_SERIES = 'series-foreign';
    /** Video with camera, slides, captions and texts. */
    public const LECTURE = 'video-sorting';
    /** Second video of the series. */
    public const SECOND = 'video-graphs';
    /** Video that Opencast is still working on. */
    public const PROCESSING = 'video-processing';
    /** Video of somebody else. */
    public const FOREIGN = 'video-foreign';

    /** @var string[] Requests as "METHOD /path" */
    public array $requests = [];
    /** @var array[] Fields of the requests that were sent with POST */
    public array $posts = [];
    /** @var array[] Videos by id */
    public array $events = [];
    /** @var string[] Titles of the series by id */
    public array $series;
    /** @var array[] Access lists of the series by id */
    public array $acl = [];
    /** @var int Status for all answers, 0 for normal ones */
    public int $status = 0;
    /** @var string Start of a path that is worked on, but whose answer is lost on the way back */
    public string $lost = '';
    /** @var \Throwable|null Error in the code of Moodle while it asks */
    public ?\Throwable $error = null;

    /**
     * Server with its videos.
     *
     * @param string $files Address of the folder with the media
     */
    public function __construct(
        /** @var string */
        private readonly string $files = 'https://opencast.example.com/static'
    ) {
        $this->series = [self::SERIES => 'Algorithms & Data', self::FOREIGN_SERIES => 'Secret research'];
        $this->events = [
            self::LECTURE => $this->event(self::LECTURE, 'Sorting lists', self::SERIES, '2026-10-05T08:00:00Z'),
            self::SECOND => $this->event(self::SECOND, 'Graphs & trees', self::SERIES, '2026-10-12T08:00:00Z'),
            self::PROCESSING => $this->event(self::PROCESSING, 'Heaps', self::SERIES, '2026-10-19T08:00:00Z', false),
            self::FOREIGN => $this->event(self::FOREIGN, 'Internal meeting', self::FOREIGN_SERIES, '2026-10-20T08:00:00Z'),
        ];
    }

    /**
     * Video in the form of the External API.
     *
     * @param string $id
     * @param string $title
     * @param string $series
     * @param string $start
     * @param bool $ready Whether it is published
     * @return array
     */
    public function event(string $id, string $title, string $series, string $start, bool $ready = true): array {
        return [
            'identifier' => $id,
            'title' => $title,
            'presenter' => ['Sarah Jenkins'],
            'description' => 'A short lecture.',
            'is_part_of' => $series,
            'series' => $this->series[$series] ?? '',
            'start' => $start,
            'created' => $start,
            'duration' => 60000,
            'processing_state' => $ready ? 'SUCCEEDED' : 'RUNNING',
            'publications' => $ready ? [$this->publication($id)] : [],
        ];
    }

    /**
     * Files of a video.
     *
     * @param string $id
     * @return array
     */
    private function publication(string $id): array {
        $url = "$this->files/$id";
        $video = ['mediatype' => 'video/mp4', 'width' => 320, 'height' => 180, 'duration' => 60000, 'has_video' => true];
        $slides = [];
        foreach ([0, 20, 40] as $second) {
            $slides[] = [
                'flavor' => 'presentation/segment+preview',
                'mediatype' => 'image/jpeg',
                'ref' => sprintf('track:track-1;time=T00:00:%02d:%dF1000', $second, $second ? 400 : 0),
                'url' => "$url/slide$second.jpg",
            ];
        }
        return [
            'channel' => 'engage-player',
            'media' => [
                $video + ['flavor' => 'presentation/delivery', 'has_audio' => false, 'url' => "$url/presentation.mp4"],
                $video + ['flavor' => 'presenter/delivery', 'has_audio' => true, 'url' => "$url/presenter.mp4"],
                ['mediatype' => 'text/vtt', 'flavor' => 'captions/delivery', 'tags' => ['lang:en'], 'url' => "$url/captions.vtt"],
            ],
            'attachments' => [
                ...$slides,
                ['flavor' => 'presentation/player+preview', 'mediatype' => 'image/jpeg', 'url' => "$url/slide0.jpg"],
            ],
            'metadata' => [['flavor' => 'mpeg-7/text', 'mediatype' => 'text/xml', 'url' => "$url/texts.xml"]],
        ];
    }

    /**
     * Answers a request.
     *
     * @param string $method
     * @param string $path
     * @param array $params
     * @return array Status and body
     */
    public function respond(string $method, string $path, array $params = []): array {
        $this->requests[] = "$method $path";
        if ($this->error) {
            throw $this->error;
        }
        if ($this->status) {
            return [$this->status, 'The server is not well'];
        }
        if ($method === 'POST' || str_starts_with($path, '/ingest/')) {
            $answer = $this->post($path, $params);
            return $this->lost !== '' && str_starts_with($path, $this->lost) ? [504, 'The answer took too long'] : $answer;
        }
        $parts = explode('/', trim($path, '/'));
        $id = rawurldecode($parts[2] ?? '');
        $data = match ($parts[1] ?? '') {
            'events' => $id === '' ? $this->find($params) : $this->events[$id] ?? null,
            'series' => $id === '' ? $this->find_series($params) : $this->one_series($id, $parts[3] ?? ''),
            'workflow-definitions' => [
                ['identifier' => 'schedule-and-upload', 'title' => 'Process upon upload'],
                ['identifier' => 'fast', 'title' => 'Fast'],
            ],
            'info' => ($parts[3] ?? '') === 'roles' ? ['ROLE_API', 'ROLE_ADMIN'] : [
                'username' => 'moodle',
                'name' => 'Moodle',
                'userrole' => 'ROLE_USER_MOODLE',
            ],
            'version' => ['default' => 'v1.11.0', 'versions' => ['v1.8.0', 'v1.11.0']],
            default => null,
        };
        return $data === null ? [404, 'Not found'] : [200, json_encode($data)];
    }

    /**
     * Videos that match a filter, the newest first.
     *
     * @param array $params
     * @return array[]
     */
    private function find(array $params): array {
        [$name, $value] = explode(':', ($params['filter'] ?? '') . ':');
        $list = array_filter($this->events, static fn(array $event): bool => match ($name) {
            'is_part_of' => $event['is_part_of'] === $value,
            'textFilter' => stripos($event['title'], $value) !== false,
            default => true,
        });
        usort($list, static fn(array $a, array $b): int => $b['start'] <=> $a['start']);
        return $list;
    }

    /**
     * Series that match a filter.
     *
     * @param array $params
     * @return array[]
     */
    private function find_series(array $params): array {
        $value = explode(':', ($params['filter'] ?? '') . ':')[1];
        $list = [];
        foreach ($this->series as $id => $title) {
            if ($value === '' || stripos($title, $value) !== false) {
                $list[] = ['identifier' => $id, 'title' => $title];
            }
        }
        return $list;
    }

    /**
     * A series or its access list.
     *
     * @param string $id
     * @param string $part
     * @return array|null
     */
    private function one_series(string $id, string $part): ?array {
        if (!isset($this->series[$id])) {
            return null;
        }
        return $part === 'acl' ? $this->acl[$id] ?? [] : ['identifier' => $id, 'title' => $this->series[$id]];
    }

    /**
     * Answers a request that changes something.
     *
     * @param string $path
     * @param array $params
     * @return array Status and body
     */
    private function post(string $path, array $params): array {
        $this->posts[$path][] = $params;
        if ($path === '/api/series') {
            $title = json_decode($params['metadata'], true)[0]['fields'][0]['value'];
            $id = 'series-' . (count($this->series) + 1);
            $this->series[$id] = $title;
            return [201, json_encode(['identifier' => $id])];
        }
        if (str_starts_with($path, '/ingest/ingest/')) {
            $this->events['video-uploaded'] = $this->event(
                'video-uploaded',
                'Uploaded',
                self::SERIES,
                '2026-10-26T08:00:00Z',
                false
            );
            return [200, '<workflow/>'];
        }
        if (str_starts_with($path, '/ingest/')) {
            return [200, '<mediapackage xmlns="http://mediapackage.opencastproject.org" id="video-uploaded"></mediapackage>'];
        }
        return [201, '{}'];
    }

    /**
     * File of a video.
     *
     * @param string $name
     * @return string|null Path of the file
     */
    public static function file(string $name): ?string {
        $path = dirname(__DIR__) . '/fixtures/media/' . basename($name);
        return is_file($path) ? $path : null;
    }
}
