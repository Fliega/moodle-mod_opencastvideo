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

/**
 * What Moodle knows about the videos in Opencast.
 *
 * Titles, lengths and states are kept in a table, so lists and reports need no request. Addresses of the files are
 * asked for when somebody opens a video, and are kept for a few minutes.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class library {
    /** Can be watched. */
    public const READY = 'ready';
    /** Opencast is still working on it. */
    public const PROCESSING = 'processing';
    /** Opencast could not process it. */
    public const FAILED = 'failed';
    /** Processed, but not published. */
    public const UNPUBLISHED = 'unpublished';
    /** Not in Opencast any more, or not in this series. */
    public const MISSING = 'missing';

    /** Seconds until a series is read again when somebody opens it. */
    private const SERIES_AGE = 300;
    /** Seconds until a video without an activity is forgotten. */
    private const KEEP = WEEKSECS;
    /** Most videos of one series. */
    public const MAX_EVENTS = 500;

    /**
     * Stored row of a video.
     *
     * @param string $eventid
     * @return \stdClass|null
     */
    public static function get_event(string $eventid): ?\stdClass {
        global $DB;
        return $DB->get_record('opencastvideo_events', ['oceventid' => $eventid]) ?: null;
    }

    /**
     * Files of a video. The addresses are signed later.
     *
     * @param string $eventid
     * @param bool $fresh Whether a kept answer is not good enough
     * @return array Null if the video is gone
     */
    public static function episode(string $eventid, bool $fresh = false): ?array {
        $cache = \cache::make('mod_opencastvideo', 'episodes');
        $key = sha1($eventid);
        $now = \core\di::get(\core\clock::class)->time();
        $kept = $fresh ? false : $cache->get($key);
        if ($kept && $kept['expires'] > $now) {
            return $kept['episode'];
        }
        try {
            $answer = \core\di::get(api_client::class)->get_event($eventid);
        } catch (api_exception $e) {
            if ($e->status !== 404) {
                throw $e;
            }
            self::mark_missing($eventid);
            $cache->delete($key);
            return null;
        }
        $episode = episode_parser::parse($answer, self::channels());
        self::store($episode);
        self::keep($episode);
        return $episode;
    }

    /**
     * Keeps the files of a video for a few minutes.
     *
     * @param array $episode
     */
    private static function keep(array $episode): void {
        if ($episode['status'] !== self::READY) {
            return;
        }
        // Addresses signed by Opencast must not be given out shortly before they end.
        $config = \core\di::get(config::class);
        $seconds = $config->signing === config::SIGN_API ? min(300, intdiv($config->validity, 4)) : 300;
        $ends = \core\di::get(\core\clock::class)->time() + $seconds;
        \cache::make('mod_opencastvideo', 'episodes')->set(sha1($episode['id']), ['episode' => $episode, 'expires' => $ends]);
    }

    /**
     * Publication channels in the order of the settings.
     *
     * @return string[]
     */
    private static function channels(): array {
        $text = (string) get_config('mod_opencastvideo', 'channels');
        return array_values(array_filter(array_map('trim', explode(',', $text)), 'strlen'));
    }

    /**
     * Asks Opencast about a video and stores the answer.
     *
     * @param string $eventid
     * @return \stdClass|null Row, null if there is no such video or no connection
     */
    public static function refresh_event(string $eventid): ?\stdClass {
        try {
            self::episode($eventid, true);
        } catch (\moodle_exception $e) {
            syncer::note($e);
        }
        return self::get_event($eventid);
    }

    /**
     * Asks Opencast about the videos of a series and stores the answer.
     *
     * @param string $seriesid
     */
    public static function refresh_series(string $seriesid): void {
        global $DB;
        $answer = \core\di::get(api_client::class)->get_series_events($seriesid, self::MAX_EVENTS);
        $found = [];
        foreach ($answer as $event) {
            // A filter that Opencast does not understand is ignored there, so the series is checked again.
            if (($event['is_part_of'] ?? '') !== $seriesid) {
                continue;
            }
            $episode = episode_parser::parse($event, self::channels());
            self::store($episode);
            self::keep($episode);
            $found[$episode['id']] = true;
        }
        if (count($answer) < self::MAX_EVENTS) {
            foreach ($DB->get_records('opencastvideo_events', ['ocseriesid' => $seriesid], '', 'id, oceventid') as $row) {
                if (!isset($found[$row->oceventid])) {
                    self::refresh_event($row->oceventid);
                }
            }
        }
    }

    /**
     * Reads a series again if the last time was a while ago. A fault leaves the list as it is.
     *
     * @param string $seriesid
     */
    public static function freshen_series(string $seriesid): void {
        $cache = \cache::make('mod_opencastvideo', 'refreshed');
        $key = sha1($seriesid);
        $now = \core\di::get(\core\clock::class)->time();
        if ((int) $cache->get($key) > $now - self::SERIES_AGE) {
            return;
        }
        // Set before the request, so that a full class does not ask at the same time.
        $cache->set($key, $now);
        try {
            self::refresh_series($seriesid);
        } catch (\moodle_exception $e) {
            syncer::note($e);
        }
    }

    /**
     * Stores what is known about a video.
     *
     * @param array $episode
     */
    private static function store(array $episode): void {
        global $DB;
        if ($episode['id'] === '') {
            return;
        }
        $now = \core\di::get(\core\clock::class)->time();
        $audio = isset($episode['streams']) ? manifest::audio($episode) : null;
        $data = [
            'ocseriesid' => $episode['seriesid'] ?: null,
            'title' => $episode['title'] !== '' ? $episode['title'] : $episode['id'],
            'presenter' => $episode['presenter'],
            'description' => $episode['description'],
            'duration' => $episode['duration'],
            'status' => $episode['status'],
            'hascaptions' => (int) !empty($episode['captions']),
            'hasslides' => (int) (!empty($episode['slides']) || $episode['texts'] !== ''),
            // Opencast signs addresses for a short time only, so the query is not kept.
            'preview' => strtok($episode['preview'], '?') ?: null,
            // For podcast apps, which want to know this before they load the file.
            'audiotype' => isset($audio['type']) ? \core_text::substr($audio['type'], 0, 50) : null,
            'audiosize' => $audio['size'] ?? 0,
            'timestart' => $episode['start'],
        ];
        $row = self::get_event($episode['id']);
        if (!$row) {
            $new = $data + ['oceventid' => $episode['id'], 'sourcehash' => $episode['hash'], 'timechecked' => $now];
            try {
                $DB->insert_record('opencastvideo_events', $new + ['timemodified' => $now]);
            } catch (\dml_write_exception $e) {
                if (!self::get_event($episode['id'])) {
                    throw $e;
                }
            }
            return;
        }
        $changed = array_filter(
            $data,
            static fn($value, string $field): bool => (string) $row->$field !== (string) $value,
            ARRAY_FILTER_USE_BOTH
        );
        if ($row->sourcehash !== $episode['hash']) {
            // The texts have to be read again.
            $changed += ['sourcehash' => $episode['hash'], 'timeindexed' => 0];
        }
        if ($changed) {
            $changed['timemodified'] = $now;
        }
        $DB->update_record('opencastvideo_events', $changed + ['id' => $row->id, 'timechecked' => $now]);
        if (($changed['status'] ?? '') === self::UNPUBLISHED) {
            self::forget_content($row);
        }
    }

    /**
     * Notes that a video is gone.
     *
     * @param string $eventid
     */
    private static function mark_missing(string $eventid): void {
        global $DB;
        $row = self::get_event($eventid);
        $now = \core\di::get(\core\clock::class)->time();
        if (!$row) {
            // Without a row, the regular task would ask for this video again and again.
            $DB->insert_record('opencastvideo_events', [
                'oceventid' => $eventid,
                'title' => $eventid,
                'status' => self::MISSING,
                'timechecked' => $now,
                'timemodified' => $now,
            ]);
            return;
        }
        // Opencast needs a moment until it knows a new upload.
        if ($row->status !== self::PROCESSING || $row->timemodified < $now - HOURSECS) {
            $DB->update_record('opencastvideo_events', ['id' => $row->id, 'status' => self::MISSING, 'timemodified' => $now]);
            self::forget_content($row);
        }
    }

    /**
     * Forgets videos that no activity shows any more, with their captions and pictures. Opencast keeps the recording,
     * and Moodle reads it again if somebody uses it later.
     */
    public static function clean_up(): void {
        global $DB;
        $old = \core\di::get(\core\clock::class)->time() - self::KEEP;
        $rows = $DB->get_records_sql(
            'SELECT e.id, e.oceventid
               FROM {opencastvideo_events} e
              WHERE e.timemodified < :old
                AND NOT EXISTS (SELECT 1 FROM {opencastvideo} o WHERE o.oceventid = e.oceventid)
                AND NOT EXISTS (SELECT 1 FROM {opencastvideo} s WHERE s.ocseriesid = e.ocseriesid)
                AND NOT EXISTS (
                    SELECT 1 FROM {opencastvideo_uploads} u WHERE u.oceventid = e.oceventid AND u.status = :processing
                )
           ORDER BY e.id',
            ['old' => $old, 'processing' => uploads::PROCESSING],
            0,
            self::MAX_EVENTS
        );
        foreach ($rows as $row) {
            self::forget_content($row);
            $DB->delete_records('opencastvideo_events', ['id' => $row->id]);
        }
    }

    /**
     * Deletes the captions, the texts of the slides and the picture of a video. They are read again if it comes back.
     *
     * @param \stdClass $row Row of the video, with id and oceventid
     */
    private static function forget_content(\stdClass $row): void {
        global $DB;
        $context = \core\context\system::instance();
        get_file_storage()->delete_area_files($context->id, 'mod_opencastvideo', previews::FILEAREA, (int) $row->id);
        $DB->delete_records('opencastvideo_index', ['oceventid' => $row->oceventid]);
        $DB->set_field('opencastvideo_events', 'timeindexed', 0, ['id' => $row->id]);
    }

    /**
     * Notes a video that Opencast is about to process.
     *
     * @param string $eventid
     * @param string $seriesid
     * @param string $title
     * @param string $presenter
     */
    public static function expect(string $eventid, string $seriesid, string $title, string $presenter): void {
        self::store([
            'id' => $eventid,
            'seriesid' => $seriesid,
            'title' => $title,
            'presenter' => $presenter,
            'description' => '',
            'duration' => 0,
            'status' => self::PROCESSING,
            'captions' => [],
            'slides' => [],
            'texts' => '',
            'preview' => '',
            'start' => \core\di::get(\core\clock::class)->time(),
            'hash' => '',
        ]);
    }

    /**
     * Videos of an activity, in the order they were recorded.
     *
     * @param activity $activity
     * @return \stdClass[] Rows
     */
    public static function events(activity $activity): array {
        return self::events_of_record($activity->record);
    }

    /**
     * Videos of the row of an activity. A hub has none of its own.
     *
     * @param \stdClass $record
     * @return \stdClass[] Rows
     */
    public static function events_of_record(\stdClass $record): array {
        global $DB;
        if ($record->displaymode === activity::MODE_SINGLE && $record->oceventid) {
            return array_values($DB->get_records('opencastvideo_events', ['oceventid' => $record->oceventid]));
        }
        if ($record->displaymode === activity::MODE_SERIES && $record->ocseriesid) {
            // Failed uploads are shown in the studio only.
            return array_values($DB->get_records_select(
                'opencastvideo_events',
                'ocseriesid = ? AND status IN (?, ?)',
                [$record->ocseriesid, self::READY, self::PROCESSING],
                'timestart, title, id',
                '*',
                0,
                self::MAX_EVENTS
            ));
        }
        return [];
    }

    /**
     * One video of an activity.
     *
     * @param activity $activity
     * @param string $eventid Empty for the first that can be watched
     * @return \stdClass|null Row, null if the video does not belong to the activity
     */
    public static function event_of(activity $activity, string $eventid): ?\stdClass {
        $events = self::events($activity);
        if ($eventid === '') {
            foreach ($events as $event) {
                if ($event->status === self::READY) {
                    return $event;
                }
            }
            return $events[0] ?? null;
        }
        foreach ($events as $event) {
            if ($event->oceventid === $eventid) {
                return $event;
            }
        }
        return null;
    }

    /**
     * Learns about the videos of an activity that was added or changed, and remembers its series for the course.
     *
     * @param \stdClass $record
     */
    public static function on_source_changed(\stdClass $record): void {
        global $DB, $USER;
        if (!\core\di::get(api_client::class)->is_configured()) {
            return;
        }
        if ($record->displaymode === activity::MODE_SINGLE && $record->oceventid) {
            self::refresh_event($record->oceventid);
        }
        if ($record->displaymode === activity::MODE_SERIES && $record->ocseriesid) {
            $title = $record->ocseriesid;
            try {
                $title = (string) (\core\di::get(api_client::class)->get_series($record->ocseriesid)['title'] ?? $title);
                self::refresh_series($record->ocseriesid);
            } catch (api_exception $e) {
                syncer::note($e);
            }
            access::remember_series((int) $record->course, $record->ocseriesid, $title, (int) $USER->id);
        }
    }
}
