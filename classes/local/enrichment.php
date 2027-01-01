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

use mod_opencastvideo\ai\factory;
use mod_opencastvideo\opencast\vtt;

/**
 * Texts written by an AI service: summary, cards and translated captions.
 *
 * Learners see them only after a teacher has read and released them.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrichment {
    /** Summary with key points. */
    public const SUMMARY = 'summary';
    /** Cards with question and answer. */
    public const CARDS = 'flashcards';
    /** Captions in another language. */
    public const TRANSLATION = 'translation';

    /** Waits for the background task. */
    public const QUEUED = 'queued';
    /** Written. */
    public const READY = 'ready';
    /** The service did not give a usable answer. */
    public const FAILED = 'failed';

    /** Longest text after a change by a teacher. */
    private const MAX_CONTENT = 1000000;
    /** Most texts one person can ask for in an hour. */
    private const MAX_PER_HOUR = 40;

    /**
     * Texts of a video.
     *
     * @param int $activityid
     * @param string $eventid
     * @param bool $published Only those that learners see
     * @return \stdClass[]
     */
    public static function get(int $activityid, string $eventid, bool $published = true): array {
        global $DB;
        $where = ['opencastvideoid' => $activityid, 'oceventid' => $eventid];
        $where += $published ? ['published' => 1, 'status' => self::READY] : [];
        return $DB->get_records('opencastvideo_aicache', $where, 'type, lang, id');
    }

    /**
     * Languages of released translations.
     *
     * @param int $activityid
     * @param string $eventid
     * @return string[]
     */
    public static function translations(int $activityid, string $eventid): array {
        global $DB;
        $where = ['opencastvideoid' => $activityid, 'oceventid' => $eventid, 'type' => self::TRANSLATION, 'published' => 1];
        return array_values($DB->get_records_menu('opencastvideo_aicache', $where + ['status' => self::READY], 'lang', 'id, lang'));
    }

    /**
     * Released translation.
     *
     * @param int $activityid
     * @param string $eventid
     * @param string $lang
     * @return array[] With start and end in milliseconds, and text
     */
    public static function translated_cues(int $activityid, string $eventid, string $lang): array {
        foreach (self::get($activityid, $eventid) as $row) {
            if ($row->type === self::TRANSLATION && $row->lang === $lang) {
                return vtt::parse($row->content);
            }
        }
        return [];
    }

    /**
     * Asks for a text. One that is there already is replaced.
     *
     * @param activity $activity
     * @param \stdClass $event
     * @param string $type
     * @param string $lang
     * @param int $userid
     */
    public static function request(activity $activity, \stdClass $event, string $type, string $lang, int $userid): void {
        global $DB;
        $activity->require('generateai', $userid);
        $provider = \core\di::get(factory::class)->get($activity->context->id, $userid);
        if (!$provider->is_enabled() || \core\di::get(factory::class)->needs_policy($userid)) {
            throw new \moodle_exception('error_off', 'mod_opencastvideo');
        }
        if (!isset(get_string_manager()->get_list_of_languages('en')[$lang])) {
            throw new \invalid_parameter_exception('lang');
        }
        if (!index::ensure($event) || !index::languages($event->oceventid)) {
            throw new \moodle_exception('error_nocaptions', 'mod_opencastvideo');
        }
        self::check_rate($userid);
        $own = ['opencastvideoid' => $activity->id, 'oceventid' => $event->oceventid, 'type' => $type, 'lang' => $lang];
        $now = \core\di::get(\core\clock::class)->time();
        $fields = [
            'provider' => \core_text::substr($provider->get_name(), 0, 64),
            'status' => self::QUEUED,
            'content' => null,
            'error' => null,
            'published' => 0,
            'usermodified' => $userid,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $id = $DB->get_field('opencastvideo_aicache', 'id', $own);
        if ($id) {
            $DB->update_record('opencastvideo_aicache', ['id' => $id] + $fields);
        } else {
            $id = $DB->insert_record('opencastvideo_aicache', $own + $fields);
        }
        $task = new \mod_opencastvideo\task\write_enrichment();
        $task->set_custom_data(['id' => (int) $id]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Stops somebody who asks for far too many texts. The service may cost money for each.
     *
     * @param int $userid
     */
    private static function check_rate(int $userid): void {
        $cache = \cache::make('mod_opencastvideo', 'requests');
        $now = \core\di::get(\core\clock::class)->time();
        $times = array_filter($cache->get($userid) ?: [], static fn(int $time): bool => $time > $now - HOURSECS);
        if (count($times) >= self::MAX_PER_HOUR) {
            throw new \moodle_exception('error_toomany', 'mod_opencastvideo');
        }
        $cache->set($userid, [...array_values($times), $now]);
    }

    /**
     * Lets the service write a text. Called by the background task.
     *
     * @param int $id
     */
    public static function write(int $id): void {
        global $DB;
        $row = $DB->get_record('opencastvideo_aicache', ['id' => $id, 'status' => self::QUEUED]);
        $activity = $row ? activity::from_id((int) $row->opencastvideoid) : null;
        if (!$activity) {
            return;
        }
        $userid = (int) $row->usermodified;
        try {
            // The right may have been taken away since the text was asked for.
            $activity->require('generateai', $userid);
            $cues = index::cues($row->oceventid, index::languages($row->oceventid)[0] ?? '');
            $provider = \core\di::get(factory::class)->get($activity->context->id, $userid);
            $language = get_string_manager()->get_list_of_languages('en')[$row->lang];
            $content = match ($row->type) {
                self::SUMMARY => $provider->generate_summary($cues, $language),
                self::CARDS => $provider->generate_flashcards($cues, $language, 12),
                self::TRANSLATION => vtt::build($provider->translate_cues($cues, $language)),
            };
            $fields = ['status' => self::READY, 'content' => fix_utf8($content)];
        } catch (\Throwable $e) {
            mtrace($e->getMessage() . ' ' . ($e->debuginfo ?? ''));
            // Without an end the page would wait for this text for ever. An error in the code is nothing for the teacher.
            $reason = $e instanceof \moodle_exception ? $e->getMessage() : get_string('error_aianswer', 'mod_opencastvideo');
            $fields = ['status' => self::FAILED, 'error' => $reason];
        }
        $now = \core\di::get(\core\clock::class)->time();
        $DB->update_record('opencastvideo_aicache', ['id' => $id, 'timemodified' => $now] + $fields);
    }

    /**
     * Row of an activity.
     *
     * @param activity $activity
     * @param int $id
     * @return \stdClass
     */
    private static function one(activity $activity, int $id): \stdClass {
        global $DB;
        return $DB->get_record('opencastvideo_aicache', ['id' => $id, 'opencastvideoid' => $activity->id], '*', MUST_EXIST);
    }

    /**
     * Stores what a teacher has corrected, and releases the text or takes it back.
     *
     * @param activity $activity
     * @param int $id
     * @param string $content
     * @param bool $published
     * @param int $userid
     */
    public static function save(activity $activity, int $id, string $content, bool $published, int $userid): void {
        global $DB;
        $activity->require('generateai', $userid);
        $row = self::one($activity, $id);
        $content = notes::clean($content, self::MAX_CONTENT);
        if ($row->status !== self::READY || $content === '') {
            throw new \moodle_exception('error_emptytext', 'mod_opencastvideo');
        }
        if ($row->type === self::TRANSLATION && !vtt::parse($content)) {
            throw new \moodle_exception('error_vtt', 'mod_opencastvideo');
        }
        $DB->update_record('opencastvideo_aicache', [
            'id' => $row->id,
            'content' => $content,
            'published' => (int) $published,
            'usermodified' => $userid,
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ]);
    }

    /**
     * Deletes a text.
     *
     * @param activity $activity
     * @param int $id
     * @param int $userid
     */
    public static function delete(activity $activity, int $id, int $userid): void {
        global $DB;
        $activity->require('generateai', $userid);
        $DB->delete_records('opencastvideo_aicache', ['id' => self::one($activity, $id)->id]);
    }

    /**
     * Summary in its parts.
     *
     * @param string $content
     * @return array With overview, and points with seconds and text
     */
    public static function parse_summary(string $content): array {
        $overview = [];
        $points = [];
        foreach (preg_split('/\R/u', $content) as $line) {
            if (preg_match('/^\s*-\s*\[(\d{1,2}(?::\d{2}){1,2})\]\s*(\S.*)$/u', $line, $found)) {
                $seconds = array_reduce(
                    explode(':', $found[1]),
                    static fn(int $sum, string $part): int => $sum * 60 + (int) $part,
                    0
                );
                $points[] = ['seconds' => $seconds, 'text' => trim($found[2])];
            } else if (trim($line) !== '') {
                $overview[] = trim($line);
            }
        }
        return ['overview' => implode(' ', $overview), 'points' => $points];
    }

    /**
     * Cards in their parts.
     *
     * @param string $content
     * @return array[] With question and answer
     */
    public static function parse_cards(string $content): array {
        preg_match_all('/^Q:\s*(\S.*?)\s*\R+A:\s*(\S.*?)\s*$/mu', $content, $found, PREG_SET_ORDER);
        return array_map(static fn(array $card): array => ['question' => $card[1], 'answer' => $card[2]], $found);
    }
}
