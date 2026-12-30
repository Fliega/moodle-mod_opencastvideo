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

namespace mod_opencastvideo\external;

use core_external\external_api;
use core_external\external_value;
use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\library;

/**
 * Checks that all web services share.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Activity that the present person may open and where they have a right.
     *
     * @param int $cmid
     * @param string $capability
     * @return activity
     */
    protected static function open(int $cmid, string $capability = 'view'): activity {
        $activity = activity::from_cmid($cmid);
        self::validate_context($activity->context);
        $activity->require('view');
        $activity->require($capability);
        return $activity;
    }

    /**
     * Video that belongs to the activity.
     *
     * @param activity $activity
     * @param string $eventid
     * @return \stdClass
     */
    protected static function video(activity $activity, string $eventid): \stdClass {
        return library::event_of($activity, $eventid) ?? throw new \moodle_exception('error_videomissing', 'mod_opencastvideo');
    }

    /**
     * Id of the course module as parameter.
     *
     * @return external_value
     */
    protected static function cmid(): external_value {
        return new external_value(PARAM_INT, 'Course module id');
    }

    /**
     * Id of a video as parameter.
     *
     * @return external_value
     */
    protected static function eventid(): external_value {
        return new external_value(PARAM_RAW, 'Id of the video in Opencast');
    }

    /**
     * Parameters by the names of the function.
     *
     * @param string $function
     * @param array $values
     * @return array
     */
    protected static function check(string $function, array $values): array {
        $parameters = call_user_func([static::class, $function . '_parameters']);
        return array_values(self::validate_parameters($parameters, array_combine(array_keys($parameters->keys), $values)));
    }
}
