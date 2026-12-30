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

use core_external\external_description;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_opencastvideo\local\access;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\previews;
use mod_opencastvideo\local\search as service;
use mod_opencastvideo\local\tokens;
use mod_opencastvideo\opencast\api_client;

/**
 * Web services for a whole course.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course extends base {
    /**
     * Parameters of search.
     *
     * @return external_function_parameters
     */
    public static function search_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Id of the course'),
            'query' => new external_value(PARAM_RAW, 'Words'),
        ]);
    }

    /**
     * Finds words in all videos of a course.
     *
     * @param int $courseid Id of the course
     * @param string $query Words
     * @return array
     */
    public static function search(int $courseid, string $query): array {
        global $USER;
        [$courseid, $query] = self::check('search', [$courseid, $query]);
        $course = get_course($courseid);
        self::validate_context(\core\context\course::instance($course->id));
        return array_map(static fn(array $hit): array => [
            'title' => $hit['event']->title,
            'activity' => $hit['activity']->name(),
            'type' => $hit['type'],
            'seconds' => $hit['seconds'],
            'text' => $hit['text'],
            'url' => $hit['activity']->url('view', ['e' => $hit['event']->oceventid, 't' => $hit['seconds']])->out(false),
            'image' => previews::url($hit['activity'], $hit['event'], $hit['seconds']),
        ], service::run($course, (int) $USER->id, $query));
    }

    /**
     * Result of search.
     *
     * @return external_description
     */
    public static function search_returns(): external_description {
        return new external_multiple_structure(new external_single_structure([
            'title' => new external_value(PARAM_RAW, 'Title of the video'),
            'activity' => new external_value(PARAM_RAW, 'Name of the activity'),
            'type' => new external_value(PARAM_ALPHA, 'title, chapter, caption or slide'),
            'seconds' => new external_value(PARAM_INT, 'Position in seconds'),
            'text' => new external_value(PARAM_RAW, 'Text that was found'),
            'url' => new external_value(PARAM_RAW, 'Address of the place'),
            'image' => new external_value(PARAM_RAW, 'Address of the preview image'),
        ]));
    }

    /**
     * Parameters of create_podcast.
     *
     * @return external_function_parameters
     */
    public static function create_podcast_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Id of the course'),
        ]);
    }

    /**
     * Creates the own podcast address for a course.
     *
     * @param int $courseid Id of the course
     * @return array
     */
    public static function create_podcast(int $courseid): array {
        global $USER;
        [$courseid] = self::check('create_podcast', [$courseid]);
        self::validate_context(\core\context\course::instance($courseid));
        if (isguestuser() || !\mod_opencastvideo\output\hub::has_podcast(get_course($courseid), (int) $USER->id)) {
            throw new \moodle_exception('error_off', 'mod_opencastvideo');
        }
        return ['url' => tokens::create_podcast($courseid, (int) $USER->id)->out(false)];
    }

    /**
     * Result of create_podcast.
     *
     * @return external_description
     */
    public static function create_podcast_returns(): external_description {
        return new external_single_structure(['url' => new external_value(PARAM_RAW, 'Address, shown only once')]);
    }

    /**
     * Parameters of delete_podcast.
     *
     * @return external_function_parameters
     */
    public static function delete_podcast_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Id of the course'),
        ]);
    }

    /**
     * Ends the own podcast address for a course.
     *
     * @param int $courseid Id of the course
     * @return array
     */
    public static function delete_podcast(int $courseid): array {
        global $USER;
        [$courseid] = self::check('delete_podcast', [$courseid]);
        self::validate_context(\core\context\course::instance($courseid));
        tokens::delete_podcast($courseid, (int) $USER->id);
        return ['ok' => true];
    }

    /**
     * Result of delete_podcast.
     *
     * @return external_description
     */
    public static function delete_podcast_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }

    /**
     * Parameters of find_sources.
     *
     * @return external_function_parameters
     */
    public static function find_sources_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Id of the course'),
            'type' => new external_value(PARAM_ALPHANUMEXT, 'series or event'),
            'query' => new external_value(PARAM_RAW, 'Words'),
        ]);
    }

    /**
     * Finds series and videos for the form of the activity.
     *
     * @param int $courseid Id of the course
     * @param string $type series or event
     * @param string $query Words
     * @return array
     */
    public static function find_sources(int $courseid, string $type, string $query): array {
        global $USER;
        [$courseid, $type, $query] = self::check('find_sources', [$courseid, $type, $query]);
        $context = \core\context\course::instance($courseid);
        self::validate_context($context);
        require_capability('mod/opencastvideo:addinstance', $context);
        $sources = new \mod_opencastvideo\local\sources($courseid, (int) $USER->id);
        return $type === 'series' ? $sources->series($query) : $sources->events($query);
    }

    /**
     * Result of find_sources.
     *
     * @return external_description
     */
    public static function find_sources_returns(): external_description {
        return new external_multiple_structure(new external_single_structure([
            'value' => new external_value(PARAM_RAW, 'Id'),
            'label' => new external_value(PARAM_RAW, 'Title'),
            'note' => new external_value(PARAM_RAW, 'Presenter, date or series'),
        ]));
    }
}
