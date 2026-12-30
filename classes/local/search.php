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
 * Finds words in all videos of a course that a person can open.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search {
    /** Shortest search. */
    public const MIN_LENGTH = 2;
    /** Most results. */
    public const MAX_RESULTS = 60;

    /**
     * Results in the order of the course and of the video.
     *
     * @param \stdClass $course
     * @param int $userid
     * @param string $query
     * @return array[] With activity, event, type, seconds and text
     */
    public static function run(\stdClass $course, int $userid, string $query): array {
        $words = preg_split('/\s+/u', trim(str_replace('"', ' ', \core_text::substr($query, 0, 200))), 8, PREG_SPLIT_NO_EMPTY);
        if (\core_text::strlen(implode('', $words)) < self::MIN_LENGTH) {
            return [];
        }
        $places = self::places($course, $userid);
        if (!$places) {
            return [];
        }
        $results = self::titles($places, $words);
        $found = [...self::chapters($places, $words), ...self::texts($places, $words)];
        usort($found, static fn(array $a, array $b): int => [$a['order'], $a['seconds']] <=> [$b['order'], $b['seconds']]);
        return array_slice([...$results, ...$found], 0, self::MAX_RESULTS);
    }

    /**
     * Videos that are searched, each in the first activity that shows it.
     *
     * @param \stdClass $course
     * @param int $userid
     * @return array[] With order, activity and event, by the id of the event
     */
    private static function places(\stdClass $course, int $userid): array {
        $list = [];
        foreach (activity::visible_in_course($course, $userid) as $activity) {
            foreach (library::events($activity) as $event) {
                if ($event->status === library::READY) {
                    $list[$event->oceventid] ??= ['order' => count($list), 'activity' => $activity, 'event' => $event];
                }
            }
        }
        return $list;
    }

    /**
     * Whether a text holds all words.
     *
     * @param string $text
     * @param string[] $words
     * @return bool
     */
    private static function has_all(string $text, array $words): bool {
        $text = \core_text::strtolower($text);
        foreach ($words as $word) {
            if (!str_contains($text, \core_text::strtolower($word))) {
                return false;
            }
        }
        return true;
    }

    /**
     * Videos with the words in their title, presenter or activity.
     *
     * @param array[] $places
     * @param string[] $words
     * @return array[]
     */
    private static function titles(array $places, array $words): array {
        $list = [];
        foreach ($places as $place) {
            $event = $place['event'];
            if (self::has_all("$event->title $event->presenter {$place['activity']->name()}", $words)) {
                $list[] = $place + ['type' => 'title', 'seconds' => 0, 'text' => (string) $event->presenter];
            }
        }
        return $list;
    }

    /**
     * Chapters with the words in their title.
     *
     * @param array[] $places
     * @param string[] $words
     * @return array[]
     */
    private static function chapters(array $places, array $words): array {
        global $DB;
        $activities = array_map(static fn(array $place): int => $place['activity']->id, $places);
        $list = [];
        $chapters = $DB->get_records_list(
            'opencastvideo_chapters',
            'opencastvideoid',
            array_unique($activities),
            'startseconds'
        );
        foreach ($chapters as $row) {
            $place = $places[$row->oceventid] ?? null;
            if ($place && $place['activity']->id === (int) $row->opencastvideoid && self::has_all($row->title, $words)) {
                $list[] = $place + ['type' => 'chapter', 'seconds' => (int) $row->startseconds, 'text' => $row->title];
            }
        }
        return $list;
    }

    /**
     * Captions and slides with the words.
     *
     * @param array[] $places
     * @param string[] $words
     * @return array[]
     */
    private static function texts(array $places, array $words): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(array_map('strval', array_keys($places)), SQL_PARAMS_NAMED);
        $where = ["oceventid $in"];
        foreach ($words as $i => $word) {
            $where[] = $DB->sql_like('content', ":word$i", false, false);
            $params["word$i"] = '%' . $DB->sql_like_escape($word) . '%';
        }
        $rows = $DB->get_records_select(
            'opencastvideo_index',
            implode(' AND ', $where),
            $params,
            'oceventid, startms, id',
            'id, oceventid, sourcetype, startms, content',
            0,
            self::MAX_RESULTS * 3
        );
        $list = [];
        foreach ($rows as $row) {
            $text = self::extract($row->content, $words[0]);
            $list[] = $places[$row->oceventid] + [
                'type' => $row->sourcetype,
                'seconds' => intdiv((int) $row->startms, 1000),
                'text' => $text,
            ];
        }
        return $list;
    }

    /**
     * Part of a long text around a word.
     *
     * @param string $text
     * @param string $word
     * @return string
     */
    private static function extract(string $text, string $word): string {
        if (\core_text::strlen($text) <= 180) {
            return $text;
        }
        $place = \core_text::strpos(\core_text::strtolower($text), \core_text::strtolower($word)) ?: 0;
        $start = max(0, $place - 60);
        return ($start ? '… ' : '') . trim(\core_text::substr($text, $start, 170)) . ' …';
    }
}
