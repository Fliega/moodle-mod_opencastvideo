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
use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\interactions;

/**
 * Web services for questions about a video.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class questions extends base {
    /**
     * Parameters of get_questions.
     *
     * @return external_function_parameters
     */
    public static function get_questions_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
        ]);
    }

    /**
     * Gives the questions about a video.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @return array
     */
    public static function get_questions(int $cmid, string $eventid): array {
        global $USER;
        [$cmid, $eventid] = self::check('get_questions', [$cmid, $eventid]);
        $activity = self::open($cmid);
        $interactions = new interactions($activity, (int) $USER->id);
        return self::export($activity, $interactions, self::video($activity, $eventid)->oceventid);
    }

    /**
     * Result of get_questions.
     *
     * @return external_description
     */
    public static function get_questions_returns(): external_description {
        return self::question_list();
    }

    /**
     * Parameters of ask_question.
     *
     * @return external_function_parameters
     */
    public static function ask_question_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'seconds' => new external_value(PARAM_INT, 'Position in seconds'),
            'content' => new external_value(PARAM_RAW, 'Plain text'),
        ]);
    }

    /**
     * Asks a question at a time of the video.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $seconds Position in seconds
     * @param string $content Plain text
     * @return array
     */
    public static function ask_question(int $cmid, string $eventid, int $seconds, string $content): array {
        global $USER;
        [$cmid, $eventid, $seconds, $content] = self::check('ask_question', [$cmid, $eventid, $seconds, $content]);
        $activity = self::open($cmid, 'participate');
        $interactions = new interactions($activity, (int) $USER->id);
        $interactions->ask(self::video($activity, $eventid), $seconds, $content);
        return self::export($activity, $interactions, self::video($activity, $eventid)->oceventid);
    }

    /**
     * Result of ask_question.
     *
     * @return external_description
     */
    public static function ask_question_returns(): external_description {
        return self::question_list();
    }

    /**
     * Parameters of reply_question.
     *
     * @return external_function_parameters
     */
    public static function reply_question_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'id' => new external_value(PARAM_INT, 'Id of the question'),
            'content' => new external_value(PARAM_RAW, 'Plain text'),
        ]);
    }

    /**
     * Replies to a question.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $id Id of the question
     * @param string $content Plain text
     * @return array
     */
    public static function reply_question(int $cmid, string $eventid, int $id, string $content): array {
        global $USER;
        [$cmid, $eventid, $id, $content] = self::check('reply_question', [$cmid, $eventid, $id, $content]);
        $activity = self::open($cmid, 'participate');
        $interactions = new interactions($activity, (int) $USER->id);
        $interactions->reply($id, $content);
        return self::export($activity, $interactions, self::video($activity, $eventid)->oceventid);
    }

    /**
     * Result of reply_question.
     *
     * @return external_description
     */
    public static function reply_question_returns(): external_description {
        return self::question_list();
    }

    /**
     * Parameters of resolve_question.
     *
     * @return external_function_parameters
     */
    public static function resolve_question_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'id' => new external_value(PARAM_INT, 'Id of the question'),
            'resolved' => new external_value(PARAM_BOOL, 'Whether it is answered'),
        ]);
    }

    /**
     * Marks a question as answered or as open.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $id Id of the question
     * @param bool $resolved Whether it is answered
     * @return array
     */
    public static function resolve_question(int $cmid, string $eventid, int $id, bool $resolved): array {
        global $USER;
        [$cmid, $eventid, $id, $resolved] = self::check('resolve_question', [$cmid, $eventid, $id, $resolved]);
        $activity = self::open($cmid, 'participate');
        $interactions = new interactions($activity, (int) $USER->id);
        $interactions->resolve($id, $resolved);
        return self::export($activity, $interactions, self::video($activity, $eventid)->oceventid);
    }

    /**
     * Result of resolve_question.
     *
     * @return external_description
     */
    public static function resolve_question_returns(): external_description {
        return self::question_list();
    }

    /**
     * Parameters of support_question.
     *
     * @return external_function_parameters
     */
    public static function support_question_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'id' => new external_value(PARAM_INT, 'Id of the question'),
        ]);
    }

    /**
     * Supports a question, or takes the support back.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $id Id of the question
     * @return array
     */
    public static function support_question(int $cmid, string $eventid, int $id): array {
        global $USER;
        [$cmid, $eventid, $id] = self::check('support_question', [$cmid, $eventid, $id]);
        $activity = self::open($cmid, 'participate');
        $interactions = new interactions($activity, (int) $USER->id);
        $interactions->toggle_support($id);
        return self::export($activity, $interactions, self::video($activity, $eventid)->oceventid);
    }

    /**
     * Result of support_question.
     *
     * @return external_description
     */
    public static function support_question_returns(): external_description {
        return self::question_list();
    }

    /**
     * Parameters of delete_question.
     *
     * @return external_function_parameters
     */
    public static function delete_question_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'id' => new external_value(PARAM_INT, 'Id'),
            'reply' => new external_value(PARAM_BOOL, 'Whether it is a reply'),
        ]);
    }

    /**
     * Deletes a question or a reply.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $id Id
     * @param bool $reply Whether it is a reply
     * @return array
     */
    public static function delete_question(int $cmid, string $eventid, int $id, bool $reply): array {
        global $USER;
        [$cmid, $eventid, $id, $reply] = self::check('delete_question', [$cmid, $eventid, $id, $reply]);
        $activity = self::open($cmid, 'participate');
        $interactions = new interactions($activity, (int) $USER->id);
        $interactions->delete($id, $reply ? interactions::REPLY : interactions::QUESTION);
        return self::export($activity, $interactions, self::video($activity, $eventid)->oceventid);
    }

    /**
     * Result of delete_question.
     *
     * @return external_description
     */
    public static function delete_question_returns(): external_description {
        return self::question_list();
    }

    /**
     * Questions for the browser.
     *
     * @param activity $activity
     * @param interactions $interactions
     * @param string $eventid
     * @return array[]
     */
    private static function export(activity $activity, interactions $interactions, string $eventid): array {
        $list = [];
        foreach ($interactions->questions($eventid) as $question) {
            $list[] = self::text($activity, $question['row']) + [
                'seconds' => (int) $question['row']->seconds,
                'resolved' => (bool) $question['row']->resolved,
                'votes' => $question['votes'],
                'supported' => $question['supported'],
                'replies' => array_map(static fn(\stdClass $reply): array => self::text($activity, $reply), $question['replies']),
            ];
        }
        return $list;
    }

    /**
     * Text of a person for the browser.
     *
     * @param activity $activity
     * @param \stdClass $row
     * @return array
     */
    private static function text(activity $activity, \stdClass $row): array {
        global $PAGE, $USER;
        static $people = [];
        $author = $people[$row->userid] ??= \core_user::get_user((int) $row->userid);
        $picture = '';
        if ($author) {
            $userpicture = new \user_picture($author);
            $userpicture->size = 1;
            $picture = $userpicture->get_url($PAGE)->out(false);
        }
        $own = (int) $row->userid === (int) $USER->id;
        return [
            'id' => (int) $row->id,
            'content' => (string) $row->content,
            'name' => $author ? fullname($author) : get_string('unknownuser'),
            'picture' => $picture,
            'teacher' => $activity->can('answer', (int) $row->userid),
            'own' => $own,
            'candelete' => $own || $activity->can('answer'),
            'time' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
        ];
    }

    /**
     * Description of a text.
     *
     * @return array
     */
    private static function text_fields(): array {
        return [
            'id' => new external_value(PARAM_INT, 'Id'),
            'content' => new external_value(PARAM_RAW, 'Plain text'),
            'name' => new external_value(PARAM_RAW, 'Name of the author'),
            'picture' => new external_value(PARAM_RAW, 'Address of the picture'),
            'teacher' => new external_value(PARAM_BOOL, 'Whether the author teaches'),
            'own' => new external_value(PARAM_BOOL, 'Whether the present person has written it'),
            'candelete' => new external_value(PARAM_BOOL, 'Whether the present person may delete it'),
            'time' => new external_value(PARAM_RAW, 'Date and time'),
        ];
    }

    /**
     * Description of the list.
     *
     * @return external_multiple_structure
     */
    private static function question_list(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure(self::text_fields() + [
            'seconds' => new external_value(PARAM_INT, 'Position in seconds'),
            'resolved' => new external_value(PARAM_BOOL, 'Whether it is answered'),
            'votes' => new external_value(PARAM_INT, 'Number of supporters'),
            'supported' => new external_value(PARAM_BOOL, 'Whether the present person supports it'),
            'replies' => new external_multiple_structure(new external_single_structure(self::text_fields())),
        ]));
    }
}
