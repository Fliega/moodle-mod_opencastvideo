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
use mod_opencastvideo\opencast\mpeg7;
use mod_opencastvideo\opencast\url_signer;
use mod_opencastvideo\opencast\vtt;

/**
 * Words that were spoken and shown in the videos.
 *
 * They belong to the video and not to an activity, so a video that is used ten times is read once.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class index {
    /** Words from captions. */
    public const CAPTION = 'caption';
    /** Words from slides. */
    public const SLIDE = 'slide';

    /**
     * Reads the texts of a video if that has not been done, or if they have changed.
     *
     * @param \stdClass $event Row of the video
     * @return bool Whether the texts are there now
     */
    public static function ensure(\stdClass $event): bool {
        global $DB;
        if ($event->status !== library::READY) {
            return false;
        }
        if ((int) $event->timeindexed > 0) {
            return true;
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_opencastvideo')->get_lock('index_' . sha1($event->oceventid), 10);
        if (!$lock) {
            return false;
        }
        try {
            // Somebody else may have done it while this request was waiting.
            if ((int) $DB->get_field('opencastvideo_events', 'timeindexed', ['id' => $event->id]) > 0) {
                return true;
            }
            self::build($event);
            return true;
        } catch (api_exception $e) {
            debugging($e->getMessage() . ' ' . $e->debuginfo, DEBUG_DEVELOPER);
            return false;
        } finally {
            $lock->release();
        }
    }

    /**
     * Reads the texts of a video and stores them.
     *
     * @param \stdClass $event
     */
    private static function build(\stdClass $event): void {
        global $DB;
        $episode = library::episode($event->oceventid);
        if (!$episode) {
            return;
        }
        $rows = [];
        foreach ($episode['captions'] as $caption) {
            foreach (vtt::parse(self::read($caption['url'])) as $cue) {
                $rows[] = self::row($event, self::CAPTION, $caption['lang'], $cue);
            }
        }
        $texts = $episode['texts'] !== '' ? mpeg7::parse(self::read($episode['texts'])) : [];
        foreach (self::slides($episode, $texts) as $slide) {
            $rows[] = self::row($event, self::SLIDE, null, $slide);
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('opencastvideo_index', ['oceventid' => $event->oceventid]);
        $DB->insert_records('opencastvideo_index', $rows);
        $now = \core\di::get(\core\clock::class)->time();
        $DB->update_record('opencastvideo_events', ['id' => $event->id, 'timeindexed' => $now]);
        $transaction->allow_commit();
    }

    /**
     * Reads a file. One that is gone counts as empty, else a single broken file would hide the others for ever.
     *
     * @param string $url
     * @return string
     */
    private static function read(string $url): string {
        try {
            return \core\di::get(api_client::class)->download(\core\di::get(url_signer::class)->sign($url, ''));
        } catch (api_exception $e) {
            if ($e->is_temporary()) {
                throw $e;
            }
            debugging($e->getMessage() . ' ' . $e->debuginfo, DEBUG_DEVELOPER);
            return '';
        }
    }

    /**
     * Slides of a video. Opencast cuts a slide into several pieces when little changes, so equal neighbours are joined.
     *
     * @param array $episode
     * @param array[] $texts Segments with their words
     * @return array[] With start, end and text
     */
    public static function slides(array $episode, array $texts): array {
        $total = $episode['duration'] * 1000;
        if (!$texts) {
            $starts = array_column($episode['slides'], 'start');
            foreach ($starts as $i => $start) {
                $texts[] = ['start' => $start, 'end' => $starts[$i + 1] ?? $total, 'text' => ''];
            }
        }
        $slides = [];
        foreach ($texts as $segment) {
            // Text recognition reads dots and lines as single letters.
            $segment['text'] = \core_text::strlen($segment['text']) < 3 ? '' : $segment['text'];
            $last = array_key_last($slides);
            if ($last !== null && $segment['text'] !== '' && self::same($slides[$last]['text'], $segment['text'])) {
                $slides[$last]['end'] = $segment['end'];
                continue;
            }
            $slides[] = $segment;
        }
        return $slides;
    }

    /**
     * Whether two texts are of the same slide. A few signs differ from one recognition to the next.
     *
     * @param string $first
     * @param string $second
     * @return bool
     */
    private static function same(string $first, string $second): bool {
        if ($first === $second) {
            return true;
        }
        $words = static fn(string $text): array => array_unique(preg_split(
            '/\W+/u',
            \core_text::strtolower($text),
            -1,
            PREG_SPLIT_NO_EMPTY
        ));
        [$one, $two] = [$words($first), $words($second)];
        $all = count(array_unique(array_merge($one, $two)));
        return $all > 0 && count(array_intersect($one, $two)) / $all >= 0.9;
    }

    /**
     * Row for the table.
     *
     * @param \stdClass $event
     * @param string $type
     * @param string|null $lang
     * @param array $part With start, end and text
     * @return array
     */
    private static function row(\stdClass $event, string $type, ?string $lang, array $part): array {
        return [
            'oceventid' => $event->oceventid,
            'sourcetype' => $type,
            'lang' => $lang,
            'startms' => $part['start'],
            'endms' => $part['end'],
            'content' => $part['text'],
        ];
    }

    /**
     * Languages of the captions.
     *
     * @param string $eventid
     * @return string[] Codes, empty text if Opencast does not say
     */
    public static function languages(string $eventid): array {
        global $DB;
        return array_map('strval', $DB->get_fieldset_sql(
            'SELECT DISTINCT lang FROM {opencastvideo_index} WHERE oceventid = ? AND sourcetype = ? ORDER BY lang',
            [$eventid, self::CAPTION]
        ));
    }

    /**
     * Captions of a video.
     *
     * @param string $eventid
     * @param string $lang
     * @return array[] With start and end in milliseconds, and text
     */
    public static function cues(string $eventid, string $lang): array {
        return self::parts(['oceventid' => $eventid, 'sourcetype' => self::CAPTION, 'lang' => $lang]);
    }

    /**
     * Texts of the slides.
     *
     * @param string $eventid
     * @return array[] With start and end in milliseconds, and text
     */
    public static function slide_texts(string $eventid): array {
        return self::parts(['oceventid' => $eventid, 'sourcetype' => self::SLIDE]);
    }

    /**
     * Stored parts in the order of the video.
     *
     * @param array $conditions
     * @return array[]
     */
    private static function parts(array $conditions): array {
        global $DB;
        $list = [];
        foreach ($DB->get_records('opencastvideo_index', $conditions, 'startms, id', 'id, startms, endms, content') as $row) {
            $list[] = ['start' => (int) $row->startms, 'end' => (int) $row->endms, 'text' => $row->content];
        }
        return $list;
    }

    /**
     * Name of a language for people.
     *
     * @param string $code
     * @return string
     */
    public static function language_name(string $code): string {
        $names = get_string_manager()->get_list_of_languages();
        $short = preg_split('/[-_]/', $code)[0];
        return $names[$code] ?? $names[$short] ?? ($code !== '' ? $code : get_string('captions', 'mod_opencastvideo'));
    }
}
