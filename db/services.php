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

/**
 * Web services of Opencast Video.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_opencastvideo_get_video' => [
        'classname' => \mod_opencastvideo\external\player::class,
        'methodname' => 'get_video',
        'description' => 'Gives everything the player needs.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'mod_opencastvideo_get_transcript' => [
        'classname' => \mod_opencastvideo\external\player::class,
        'methodname' => 'get_transcript',
        'description' => 'Gives the spoken words and the slides.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'mod_opencastvideo_save_progress' => [
        'classname' => \mod_opencastvideo\external\player::class,
        'methodname' => 'save_progress',
        'description' => 'Saves which parts were watched.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_toggle_moment' => [
        'classname' => \mod_opencastvideo\external\player::class,
        'methodname' => 'toggle_moment',
        'description' => 'Marks a key moment, or takes the mark away.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_answer_poll' => [
        'classname' => \mod_opencastvideo\external\player::class,
        'methodname' => 'answer_poll',
        'description' => 'Answers a poll.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_get_notes' => [
        'classname' => \mod_opencastvideo\external\notes::class,
        'methodname' => 'get_notes',
        'description' => 'Gives the own notes for a video.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'mod_opencastvideo_save_note' => [
        'classname' => \mod_opencastvideo\external\notes::class,
        'methodname' => 'save_note',
        'description' => 'Adds or changes an own note.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_delete_note' => [
        'classname' => \mod_opencastvideo\external\notes::class,
        'methodname' => 'delete_note',
        'description' => 'Deletes an own note.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_get_questions' => [
        'classname' => \mod_opencastvideo\external\questions::class,
        'methodname' => 'get_questions',
        'description' => 'Gives the questions about a video.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'mod_opencastvideo_ask_question' => [
        'classname' => \mod_opencastvideo\external\questions::class,
        'methodname' => 'ask_question',
        'description' => 'Asks a question at a time of the video.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_reply_question' => [
        'classname' => \mod_opencastvideo\external\questions::class,
        'methodname' => 'reply_question',
        'description' => 'Replies to a question.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_resolve_question' => [
        'classname' => \mod_opencastvideo\external\questions::class,
        'methodname' => 'resolve_question',
        'description' => 'Marks a question as answered or as open.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_support_question' => [
        'classname' => \mod_opencastvideo\external\questions::class,
        'methodname' => 'support_question',
        'description' => 'Supports a question, or takes the support back.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_delete_question' => [
        'classname' => \mod_opencastvideo\external\questions::class,
        'methodname' => 'delete_question',
        'description' => 'Deletes a question or a reply.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_save_chapters' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'save_chapters',
        'description' => 'Replaces the chapters of a video.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_suggest_chapters' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'suggest_chapters',
        'description' => 'Proposes chapters from the slides.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'mod_opencastvideo_save_poll' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'save_poll',
        'description' => 'Adds or changes a poll.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_delete_poll' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'delete_poll',
        'description' => 'Deletes a poll with its votes.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_create_guest_link' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'create_guest_link',
        'description' => 'Creates a link for a guest.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_revoke_guest_link' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'revoke_guest_link',
        'description' => 'Ends a link for a guest.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_start_upload' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'start_upload',
        'description' => 'Starts an upload.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_finish_upload' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'finish_upload',
        'description' => 'Hands a complete upload to Opencast.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_delete_upload' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'delete_upload',
        'description' => 'Stops an upload, or removes it from the list.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_get_uploads' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'get_uploads',
        'description' => 'Gives the state of the uploads of an activity.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'mod_opencastvideo_request_text' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'request_text',
        'description' => 'Asks the AI service for a text.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_save_text' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'save_text',
        'description' => 'Stores a text of the AI service after it was read, and releases it.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_delete_text' => [
        'classname' => \mod_opencastvideo\external\studio::class,
        'methodname' => 'delete_text',
        'description' => 'Deletes a text of the AI service.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_search' => [
        'classname' => \mod_opencastvideo\external\course::class,
        'methodname' => 'search',
        'description' => 'Finds words in all videos of a course.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
    ],
    'mod_opencastvideo_create_podcast' => [
        'classname' => \mod_opencastvideo\external\course::class,
        'methodname' => 'create_podcast',
        'description' => 'Creates the own podcast address for a course.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_delete_podcast' => [
        'classname' => \mod_opencastvideo\external\course::class,
        'methodname' => 'delete_podcast',
        'description' => 'Ends the own podcast address for a course.',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_opencastvideo_find_sources' => [
        'classname' => \mod_opencastvideo\external\course::class,
        'methodname' => 'find_sources',
        'description' => 'Finds series and videos for the form of the activity.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
    ],
];
