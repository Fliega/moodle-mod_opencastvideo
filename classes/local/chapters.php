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

/**
 * Chapters of a video in an activity.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chapters {
    /** Most chapters of one video. */
    public const MAX = 100;

    /**
     * Chapters in the order of the video.
     *
     * @param int $activityid
     * @param string $eventid
     * @return array[] With seconds and title
     */
    public static function get(int $activityid, string $eventid): array {
        global $DB;
        $own = ['opencastvideoid' => $activityid, 'oceventid' => $eventid];
        $list = [];
        foreach ($DB->get_records('opencastvideo_chapters', $own, 'startseconds, id') as $row) {
            $list[] = ['seconds' => (int) $row->startseconds, 'title' => $row->title];
        }
        return $list;
    }

    /**
     * Replaces the chapters of a video.
     *
     * @param int $activityid
     * @param \stdClass $event Row of the video
     * @param array[] $chapters With seconds and title
     */
    public static function save(int $activityid, \stdClass $event, array $chapters): void {
        global $DB;
        $rows = [];
        $now = \core\di::get(\core\clock::class)->time();
        foreach (array_slice($chapters, 0, self::MAX) as $chapter) {
            $title = \core_text::substr(trim(preg_replace('/\s+/u', ' ', (string) $chapter['title'])), 0, 255);
            $seconds = max(0, (int) $chapter['seconds']);
            if ($title === '' || ($event->duration && $seconds >= $event->duration)) {
                continue;
            }
            // Two chapters cannot start at the same second. The later entry counts.
            $rows[$seconds] = [
                'opencastvideoid' => $activityid,
                'oceventid' => $event->oceventid,
                'title' => $title,
                'startseconds' => $seconds,
                'timemodified' => $now,
            ];
        }
        ksort($rows);
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('opencastvideo_chapters', ['opencastvideoid' => $activityid, 'oceventid' => $event->oceventid]);
        $DB->insert_records('opencastvideo_chapters', array_values($rows));
        $transaction->allow_commit();
    }

    /**
     * Proposes chapters from the texts on the slides: a new chapter starts where a slide with a new heading appears.
     *
     * @param \stdClass $event Row of the video
     * @return array[] With seconds and title
     */
    public static function suggest(\stdClass $event): array {
        // Parts shorter than this are too small for a chapter: at most about fifteen for one video.
        $gap = max(20, intdiv((int) $event->duration, 15)) * 1000;
        $list = [];
        $last = -$gap;
        foreach (index::slide_texts($event->oceventid) as $slide) {
            $title = self::heading($slide['text']);
            if ($title === '' || $slide['start'] - $last < $gap || in_array($title, array_column($list, 'title'), true)) {
                continue;
            }
            $list[] = ['seconds' => intdiv($slide['start'], 1000), 'title' => $title];
            $last = $slide['start'];
        }
        if ($list) {
            // The first chapter always begins with the video.
            $list[0]['seconds'] = 0;
        }
        return $list;
    }

    /**
     * First words of a slide.
     *
     * @param string $text
     * @return string
     */
    private static function heading(string $text): string {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $title = '';
        foreach (array_slice($words, 0, 7) as $word) {
            if (\core_text::strlen("$title $word") > 48) {
                break;
            }
            $title = trim("$title $word");
        }
        return preg_match('/\p{L}{3}/u', $title) ? rtrim($title, ' ,;:-') : '';
    }
}
