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
 * Grades from the watched share.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grades {
    /**
     * Grades in the form of the gradebook.
     *
     * @param \stdClass $record Row of the activity
     * @param int $userid 0 for everybody
     * @return \stdClass[] By user
     */
    public static function for_gradebook(\stdClass $record, int $userid = 0): array {
        global $DB;
        $max = (int) $record->grade;
        if ($max <= 0) {
            return [];
        }
        $conditions = ['opencastvideoid' => $record->id] + ($userid ? ['userid' => $userid] : []);
        $rows = $DB->get_recordset(
            'opencastvideo_analytics',
            $conditions,
            'userid',
            'id, userid, oceventid, percentwatched, timemodified'
        );
        $people = [];
        $times = [];
        foreach ($rows as $row) {
            $people[$row->userid][$row->oceventid] = $row;
            $times[$row->userid] = max($times[$row->userid] ?? 0, (int) $row->timemodified);
        }
        $rows->close();
        if (!$people) {
            return [];
        }
        $events = library::events_of_record($record);
        $grades = [];
        foreach ($people as $id => $own) {
            $grades[$id] = (object) [
                'userid' => $id,
                'rawgrade' => $max * self::share(progress::overall($events, $own), (int) $record->completionwatchpct),
                'datesubmitted' => $times[$id],
            ];
        }
        return $grades;
    }

    /**
     * Part of the full grade. Who reaches the share that the teacher asks for gets the full grade.
     *
     * @param int $percent
     * @param int $required Percent, 0 if nothing is asked for
     * @return float From 0 to 1
     */
    public static function share(int $percent, int $required): float {
        return min(1.0, $percent / ($required ?: 100));
    }
}
