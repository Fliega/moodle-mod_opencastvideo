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
use mod_opencastvideo\local\chapters;
use mod_opencastvideo\local\enrichment;
use mod_opencastvideo\local\index;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\tokens;
use mod_opencastvideo\local\uploads;

/**
 * Web services for teachers.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class studio extends base {
    /**
     * Parameters of save_chapters.
     *
     * @return external_function_parameters
     */
    public static function save_chapters_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'chapters' => new external_multiple_structure(new external_single_structure([
                'seconds' => new external_value(PARAM_INT, 'Start in seconds'),
                'title' => new external_value(PARAM_RAW, 'Title'),
            ])),
        ]);
    }

    /**
     * Replaces the chapters of a video.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param array[] $chapters Chapters
     * @return array
     */
    public static function save_chapters(int $cmid, string $eventid, array $chapters): array {
        [$cmid, $eventid, $chapters] = self::check('save_chapters', [$cmid, $eventid, $chapters]);
        $activity = self::open($cmid, 'manage');
        $event = self::video($activity, $eventid);
        chapters::save($activity->id, $event, $chapters);
        return chapters::get($activity->id, $event->oceventid);
    }

    /**
     * Result of save_chapters.
     *
     * @return external_description
     */
    public static function save_chapters_returns(): external_description {
        return new external_multiple_structure(new external_single_structure([
            'seconds' => new external_value(PARAM_INT, 'Start in seconds'),
            'title' => new external_value(PARAM_RAW, 'Title'),
        ]));
    }

    /**
     * Parameters of suggest_chapters.
     *
     * @return external_function_parameters
     */
    public static function suggest_chapters_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
        ]);
    }

    /**
     * Proposes chapters from the slides.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @return array
     */
    public static function suggest_chapters(int $cmid, string $eventid): array {
        [$cmid, $eventid] = self::check('suggest_chapters', [$cmid, $eventid]);
        $activity = self::open($cmid, 'manage');
        $event = self::video($activity, $eventid);
        index::ensure($event);
        return chapters::suggest($event);
    }

    /**
     * Result of suggest_chapters.
     *
     * @return external_description
     */
    public static function suggest_chapters_returns(): external_description {
        return new external_multiple_structure(new external_single_structure([
            'seconds' => new external_value(PARAM_INT, 'Start in seconds'),
            'title' => new external_value(PARAM_RAW, 'Title'),
        ]));
    }

    /**
     * Parameters of save_poll.
     *
     * @return external_function_parameters
     */
    public static function save_poll_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'id' => new external_value(PARAM_INT, 'Id of the poll, 0 for a new one'),
            'seconds' => new external_value(PARAM_INT, 'Position in seconds'),
            'content' => new external_value(PARAM_RAW, 'Question'),
            'options' => new external_multiple_structure(new external_value(PARAM_RAW, 'Answer')),
        ]);
    }

    /**
     * Adds or changes a poll.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $id Id of the poll, 0 for a new one
     * @param int $seconds Position in seconds
     * @param string $content Question
     * @param array[] $options Answers
     * @return array
     */
    public static function save_poll(
        int $cmid,
        string $eventid,
        int $id,
        int $seconds,
        string $content,
        array $options
    ): array {
        global $USER;
        [
            $cmid,
            $eventid,
            $id,
            $seconds,
            $content,
            $options,
        ] = self::check('save_poll', [$cmid, $eventid, $id, $seconds, $content, $options]);
        $activity = self::open($cmid, 'manage');
        $event = self::video($activity, $eventid);
        (new interactions($activity, (int) $USER->id))->save_poll($event, $id, $seconds, $content, $options);
        return ['ok' => true];
    }

    /**
     * Result of save_poll.
     *
     * @return external_description
     */
    public static function save_poll_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }

    /**
     * Parameters of delete_poll.
     *
     * @return external_function_parameters
     */
    public static function delete_poll_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'id' => new external_value(PARAM_INT, 'Id of the poll'),
        ]);
    }

    /**
     * Deletes a poll with its votes.
     *
     * @param int $cmid Course module id
     * @param int $id Id of the poll
     * @return array
     */
    public static function delete_poll(int $cmid, int $id): array {
        global $USER;
        [$cmid, $id] = self::check('delete_poll', [$cmid, $id]);
        $activity = self::open($cmid, 'manage');
        (new interactions($activity, (int) $USER->id))->delete_poll($id);
        return ['ok' => true];
    }

    /**
     * Result of delete_poll.
     *
     * @return external_description
     */
    public static function delete_poll_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }

    /**
     * Parameters of create_guest_link.
     *
     * @return external_function_parameters
     */
    public static function create_guest_link_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'label' => new external_value(PARAM_RAW, 'Who the link is for'),
            'days' => new external_value(PARAM_INT, 'Days the link is open'),
        ]);
    }

    /**
     * Creates a link for a guest.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param string $label Who the link is for
     * @param int $days Days the link is open
     * @return array
     */
    public static function create_guest_link(int $cmid, string $eventid, string $label, int $days): array {
        global $USER;
        [$cmid, $eventid, $label, $days] = self::check('create_guest_link', [$cmid, $eventid, $label, $days]);
        $activity = self::open($cmid, 'createguestlink');
        $url = tokens::create_guest($activity, self::video($activity, $eventid), (int) $USER->id, $label, $days);
        return ['url' => $url->out(false)];
    }

    /**
     * Result of create_guest_link.
     *
     * @return external_description
     */
    public static function create_guest_link_returns(): external_description {
        return new external_single_structure(['url' => new external_value(PARAM_RAW, 'Address, shown only once')]);
    }

    /**
     * Parameters of revoke_guest_link.
     *
     * @return external_function_parameters
     */
    public static function revoke_guest_link_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'id' => new external_value(PARAM_INT, 'Id of the link'),
        ]);
    }

    /**
     * Ends a link for a guest.
     *
     * @param int $cmid Course module id
     * @param int $id Id of the link
     * @return array
     */
    public static function revoke_guest_link(int $cmid, int $id): array {
        global $USER;
        [$cmid, $id] = self::check('revoke_guest_link', [$cmid, $id]);
        $activity = self::open($cmid, 'createguestlink');
        tokens::revoke_guest($activity, $id, (int) $USER->id);
        return ['ok' => true];
    }

    /**
     * Result of revoke_guest_link.
     *
     * @return external_description
     */
    public static function revoke_guest_link_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }

    /**
     * Parameters of start_upload.
     *
     * @return external_function_parameters
     */
    public static function start_upload_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'title' => new external_value(PARAM_RAW, 'Title of the recording'),
            'presenter' => new external_value(PARAM_RAW, 'Who is speaking'),
            'seriesid' => new external_value(PARAM_RAW, 'Id of the series, empty for a new one'),
            'workflow' => new external_value(PARAM_RAW, 'Id of the workflow'),
            'clips' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Name of the file'),
                'size' => new external_value(PARAM_INT, 'Bytes'),
                'kind' => new external_value(PARAM_ALPHA, 'presenter or presentation'),
                'title' => new external_value(PARAM_RAW, 'Title of the chapter'),
                'duration' => new external_value(PARAM_INT, 'Length in seconds'),
            ])),
        ]);
    }

    /**
     * Starts an upload.
     *
     * @param int $cmid Course module id
     * @param string $title Title of the recording
     * @param string $presenter Who is speaking
     * @param string $seriesid Id of the series, empty for a new one
     * @param string $workflow Id of the workflow
     * @param array[] $clips Files in their order
     * @return array
     */
    public static function start_upload(
        int $cmid,
        string $title,
        string $presenter,
        string $seriesid,
        string $workflow,
        array $clips
    ): array {
        global $USER;
        [
            $cmid,
            $title,
            $presenter,
            $seriesid,
            $workflow,
            $clips,
        ] = self::check('start_upload', [$cmid, $title, $presenter, $seriesid, $workflow, $clips]);
        $activity = self::open($cmid, 'manage');
        $data = ['title' => $title, 'presenter' => $presenter, 'seriesid' => $seriesid, 'workflow' => $workflow, 'clips' => $clips];
        $upload = uploads::start($activity, (int) $USER->id, $data);
        return ['id' => (int) $upload->id, 'chunk' => uploads::chunk_size()];
    }

    /**
     * Result of start_upload.
     *
     * @return external_description
     */
    public static function start_upload_returns(): external_description {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Id of the upload'),
            'chunk' => new external_value(PARAM_INT, 'Bytes in one piece'),
        ]);
    }

    /**
     * Parameters of finish_upload.
     *
     * @return external_function_parameters
     */
    public static function finish_upload_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'Id of the upload'),
        ]);
    }

    /**
     * Hands a complete upload to Opencast.
     *
     * @param int $id Id of the upload
     * @return array
     */
    public static function finish_upload(int $id): array {
        global $USER;
        [$id] = self::check('finish_upload', [$id]);
        $upload = uploads::own($id, (int) $USER->id);
        $activity = activity::from_id((int) $upload->opencastvideoid);
        if (!$activity) {
            throw new \moodle_exception('error_noaccess', 'mod_opencastvideo');
        }
        self::open((int) $activity->cm->id, 'manage');
        uploads::finish($upload);
        return ['ok' => true];
    }

    /**
     * Result of finish_upload.
     *
     * @return external_description
     */
    public static function finish_upload_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }

    /**
     * Parameters of delete_upload.
     *
     * @return external_function_parameters
     */
    public static function delete_upload_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'id' => new external_value(PARAM_INT, 'Id of the upload'),
        ]);
    }

    /**
     * Stops an upload, or removes it from the list.
     *
     * @param int $cmid Course module id
     * @param int $id Id of the upload
     * @return array
     */
    public static function delete_upload(int $cmid, int $id): array {
        global $USER;
        [$cmid, $id] = self::check('delete_upload', [$cmid, $id]);
        self::open($cmid, 'manage');
        uploads::delete(uploads::own($id, (int) $USER->id));
        return ['ok' => true];
    }

    /**
     * Result of delete_upload.
     *
     * @return external_description
     */
    public static function delete_upload_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }

    /**
     * Parameters of get_uploads.
     *
     * @return external_function_parameters
     */
    public static function get_uploads_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
        ]);
    }

    /**
     * Gives the state of the uploads of an activity.
     *
     * @param int $cmid Course module id
     * @return array
     */
    public static function get_uploads(int $cmid): array {
        global $USER;
        [$cmid] = self::check('get_uploads', [$cmid]);
        $activity = self::open($cmid, 'manage');
        return array_map(static fn(\stdClass $upload): array => [
            'id' => (int) $upload->id,
            'title' => $upload->title,
            'status' => $upload->status,
            'error' => (string) $upload->error,
            'own' => (int) $upload->userid === (int) $USER->id,
            'time' => userdate($upload->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
        ], array_values(uploads::of_activity($activity)));
    }

    /**
     * Result of get_uploads.
     *
     * @return external_description
     */
    public static function get_uploads_returns(): external_description {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Id'),
            'title' => new external_value(PARAM_RAW, 'Title'),
            'status' => new external_value(PARAM_ALPHA, 'State'),
            'error' => new external_value(PARAM_RAW, 'Reason of a fault'),
            'own' => new external_value(PARAM_BOOL, 'Whether the present person has sent it'),
            'time' => new external_value(PARAM_RAW, 'Date and time'),
        ]));
    }

    /**
     * Parameters of request_text.
     *
     * @return external_function_parameters
     */
    public static function request_text_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'type' => new external_value(PARAM_ALPHANUMEXT, 'summary, flashcards or translation'),
            'lang' => new external_value(PARAM_ALPHANUMEXT, 'Language to write in'),
        ]);
    }

    /**
     * Asks the AI service for a text.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param string $type summary, flashcards or translation
     * @param string $lang Language to write in
     * @return array
     */
    public static function request_text(int $cmid, string $eventid, string $type, string $lang): array {
        global $USER;
        [$cmid, $eventid, $type, $lang] = self::check('request_text', [$cmid, $eventid, $type, $lang]);
        $activity = self::open($cmid, 'generateai');
        if (!in_array($type, [enrichment::SUMMARY, enrichment::CARDS, enrichment::TRANSLATION], true)) {
            throw new \invalid_parameter_exception('type');
        }
        enrichment::request($activity, self::video($activity, $eventid), $type, $lang, (int) $USER->id);
        return ['ok' => true];
    }

    /**
     * Result of request_text.
     *
     * @return external_description
     */
    public static function request_text_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }

    /**
     * Parameters of save_text.
     *
     * @return external_function_parameters
     */
    public static function save_text_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'id' => new external_value(PARAM_INT, 'Id of the text'),
            'content' => new external_value(PARAM_RAW, 'Text'),
            'published' => new external_value(PARAM_BOOL, 'Whether learners see it'),
        ]);
    }

    /**
     * Stores a text of the AI service after it was read, and releases it.
     *
     * @param int $cmid Course module id
     * @param int $id Id of the text
     * @param string $content Text
     * @param bool $published Whether learners see it
     * @return array
     */
    public static function save_text(int $cmid, int $id, string $content, bool $published): array {
        global $USER;
        [$cmid, $id, $content, $published] = self::check('save_text', [$cmid, $id, $content, $published]);
        $activity = self::open($cmid, 'generateai');
        enrichment::save($activity, $id, $content, $published, (int) $USER->id);
        return ['ok' => true];
    }

    /**
     * Result of save_text.
     *
     * @return external_description
     */
    public static function save_text_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }

    /**
     * Parameters of delete_text.
     *
     * @return external_function_parameters
     */
    public static function delete_text_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'id' => new external_value(PARAM_INT, 'Id of the text'),
        ]);
    }

    /**
     * Deletes a text of the AI service.
     *
     * @param int $cmid Course module id
     * @param int $id Id of the text
     * @return array
     */
    public static function delete_text(int $cmid, int $id): array {
        global $USER;
        [$cmid, $id] = self::check('delete_text', [$cmid, $id]);
        $activity = self::open($cmid, 'generateai');
        enrichment::delete($activity, $id, (int) $USER->id);
        return ['ok' => true];
    }

    /**
     * Result of delete_text.
     *
     * @return external_description
     */
    public static function delete_text_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }
}
