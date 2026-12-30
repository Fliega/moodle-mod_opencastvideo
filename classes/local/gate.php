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
 * Entry to files that are opened with a login or with the link of a guest.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gate {
    /**
     * Activity and video of a request for a file.
     *
     * @param int $cmid 0 if there is a secret
     * @param string $eventid
     * @param string $token Secret of a guest link
     * @return array Activity and row of the video
     */
    public static function open(int $cmid, string $eventid, string $token): array {
        if ($token !== '') {
            $guest = tokens::open_guest($token);
            if (!$guest || ($eventid !== '' && $guest['event']->oceventid !== $eventid)) {
                self::refuse();
            }
            return [$guest['activity'], $guest['event']];
        }
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'opencastvideo');
        require_course_login($course, true, $cm, false, true);
        $activity = activity::from_cmid($cmid);
        $activity->require('view');
        \core\session\manager::write_close();
        return [$activity, library::event_of($activity, $eventid) ?? self::refuse()];
    }

    /**
     * Answers that there is nothing.
     *
     * @return never
     */
    public static function refuse(): never {
        header('HTTP/1.0 404 Not Found');
        die();
    }
}
