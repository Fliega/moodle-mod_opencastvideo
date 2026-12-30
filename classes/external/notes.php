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
use mod_opencastvideo\local\notes as service;

/**
 * Web services for private notes.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notes extends base {
    /**
     * Parameters of get_notes.
     *
     * @return external_function_parameters
     */
    public static function get_notes_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
        ]);
    }

    /**
     * Gives the own notes for a video.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @return array
     */
    public static function get_notes(int $cmid, string $eventid): array {
        global $USER;
        [$cmid, $eventid] = self::check('get_notes', [$cmid, $eventid]);
        $activity = self::open($cmid);
        $notes = new service($activity, (int) $USER->id);
        return array_map(
            static fn(\stdClass $note): array => self::export($notes, $note),
            array_values($notes->get(self::video($activity, $eventid)->oceventid))
        );
    }

    /**
     * Result of get_notes.
     *
     * @return external_description
     */
    public static function get_notes_returns(): external_description {
        return new external_multiple_structure(self::note());
    }

    /**
     * Parameters of save_note.
     *
     * @return external_function_parameters
     */
    public static function save_note_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'id' => new external_value(PARAM_INT, 'Id of the note, 0 for a new one'),
            'seconds' => new external_value(PARAM_INT, 'Position in seconds'),
            'content' => new external_value(PARAM_RAW, 'Plain text'),
            'slide' => new external_value(PARAM_BOOL, 'Whether to keep the slide of this moment'),
        ]);
    }

    /**
     * Adds or changes an own note.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $id Id of the note, 0 for a new one
     * @param int $seconds Position in seconds
     * @param string $content Plain text
     * @param bool $slide Whether to keep the slide of this moment
     * @return array
     */
    public static function save_note(
        int $cmid,
        string $eventid,
        int $id,
        int $seconds,
        string $content,
        bool $slide
    ): array {
        global $USER;
        [
            $cmid,
            $eventid,
            $id,
            $seconds,
            $content,
            $slide,
        ] = self::check('save_note', [$cmid, $eventid, $id, $seconds, $content, $slide]);
        $activity = self::open($cmid, 'participate');
        $event = self::video($activity, $eventid);
        $notes = new service($activity, (int) $USER->id);
        $note = $id ? $notes->update($id, $content) : $notes->add($event, $seconds, $content, $slide);
        return self::export($notes, $note);
    }

    /**
     * Result of save_note.
     *
     * @return external_description
     */
    public static function save_note_returns(): external_description {
        return self::note();
    }

    /**
     * Parameters of delete_note.
     *
     * @return external_function_parameters
     */
    public static function delete_note_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'id' => new external_value(PARAM_INT, 'Id of the note'),
        ]);
    }

    /**
     * Deletes an own note.
     *
     * @param int $cmid Course module id
     * @param int $id Id of the note
     * @return array
     */
    public static function delete_note(int $cmid, int $id): array {
        global $USER;
        [$cmid, $id] = self::check('delete_note', [$cmid, $id]);
        $activity = self::open($cmid);
        (new service($activity, (int) $USER->id))->delete($id);
        return ['ok' => true];
    }

    /**
     * Result of delete_note.
     *
     * @return external_description
     */
    public static function delete_note_returns(): external_description {
        return new external_single_structure(['ok' => new external_value(PARAM_BOOL, 'Done')]);
    }

    /**
     * Note for the browser.
     *
     * @param service $notes
     * @param \stdClass $note
     * @return array
     */
    private static function export(service $notes, \stdClass $note): array {
        return [
            'id' => (int) $note->id,
            'eventid' => $note->oceventid,
            'seconds' => (int) $note->seconds,
            'content' => (string) $note->content,
            'image' => $notes->image_url($note),
        ];
    }

    /**
     * Description of a note.
     *
     * @return external_single_structure
     */
    private static function note(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Id'),
            'eventid' => new external_value(PARAM_RAW, 'Id of the video'),
            'seconds' => new external_value(PARAM_INT, 'Position in seconds'),
            'content' => new external_value(PARAM_RAW, 'Plain text'),
            'image' => new external_value(PARAM_RAW, 'Address of the slide, or empty'),
        ]);
    }
}
