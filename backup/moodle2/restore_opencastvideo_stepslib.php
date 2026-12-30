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

use mod_opencastvideo\local\access;
use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;

/**
 * Reads an activity from a backup.
 *
 * A backup file can be changed by hand. Without a check, somebody could restore a video that they may not use.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_opencastvideo_activity_structure_step extends restore_activity_structure_step {
    /** @var bool Whether the video in the backup may not be used here */
    private bool $denied = false;

    #[\Override]
    protected function define_structure() {
        $base = '/activity/opencastvideo';
        $paths = [
            new restore_path_element('opencastvideo', $base),
            new restore_path_element('opencastvideo_chapter', "$base/chapters/chapter"),
            new restore_path_element('opencastvideo_aitext', "$base/aitexts/aitext"),
            new restore_path_element('opencastvideo_poll', "$base/polls/poll"),
        ];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('opencastvideo_answer', "$base/polls/poll/answers/answer");
            $paths[] = new restore_path_element('opencastvideo_note', "$base/notes/note");
            $paths[] = new restore_path_element('opencastvideo_progressrow', "$base/progressrows/progressrow");
            $paths[] = new restore_path_element('opencastvideo_post', "$base/posts/post");
            $paths[] = new restore_path_element('opencastvideo_support', "$base/posts/post/supports/support");
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * The activity itself.
     *
     * @param array $data
     */
    protected function process_opencastvideo($data): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/opencastvideo/lib.php');
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $data->retentionstate = $data->retentionnotified = 0;
        $data->grade = (int) $data->grade < 0 ? -(int) $this->get_mappingid('scale', -(int) $data->grade) : (int) $data->grade;
        $data->grade = min(100, $data->grade);
        $data->completionwatchpct = max(0, min(100, (int) $data->completionwatchpct));
        $data = opencastvideo_clean_source($data);
        $access = new access((int) $data->course, (int) $this->task->get_userid());
        $this->denied = ($data->oceventid && !$access->can_use_event($data->oceventid))
            || ($data->ocseriesid && !$access->can_use_series($data->ocseriesid));
        if ($this->denied) {
            $data->oceventid = $data->ocseriesid = null;
            $this->log(get_string('restore_denied', 'mod_opencastvideo', $data->name), backup::LOG_WARNING);
        }
        $this->apply_activity_instance($DB->insert_record('opencastvideo', $data));
    }

    /**
     * Prepares a row of a table that belongs to the activity.
     *
     * @param array $data
     * @param string $person Field with the id of a person
     * @return \stdClass|null Null if the row cannot be used here
     */
    private function row(array $data, string $person = ''): ?\stdClass {
        $data = (object) $data;
        $data->oldid = $data->id;
        $data->opencastvideoid = $this->get_new_parentid('opencastvideo');
        if ($person !== '') {
            $data->$person = (int) $this->get_mappingid('user', $data->$person);
        }
        return $this->denied ? null : $data;
    }

    /**
     * A chapter.
     *
     * @param array $data
     */
    protected function process_opencastvideo_chapter($data): void {
        global $DB;
        if ($row = $this->row($data)) {
            $DB->insert_record('opencastvideo_chapters', $row);
        }
    }

    /**
     * A summary, flashcards or a translation.
     *
     * @param array $data
     */
    protected function process_opencastvideo_aitext($data): void {
        global $DB;
        if ($row = $this->row($data, 'usermodified')) {
            $row->status = 'ready';
            $DB->insert_record('opencastvideo_aicache', $row);
        }
    }

    /**
     * A poll. It is teaching material, so it comes back without the people too.
     *
     * @param array $data
     */
    protected function process_opencastvideo_poll($data): void {
        global $DB;
        if ($row = $this->row($data, 'userid')) {
            $row->type = interactions::POLL;
            $row->userid = $row->userid ?: (int) $this->task->get_userid();
            $row->parentid = 0;
            $this->set_mapping('opencastvideo_poll', $row->oldid, $DB->insert_record('opencastvideo_interactions', $row));
        }
    }

    /**
     * An answer to a poll.
     *
     * @param array $data
     */
    protected function process_opencastvideo_answer($data): void {
        $this->vote($data, 'opencastvideo_poll');
    }

    /**
     * A question, a reply or a key moment.
     *
     * @param array $data
     */
    protected function process_opencastvideo_post($data): void {
        global $DB;
        $row = $this->row($data, 'userid');
        if (!$row || !$row->userid || !in_array($row->type, $this->post_types(), true)) {
            return;
        }
        $row->parentid = $row->type === interactions::REPLY ? (int) $this->get_mappingid('opencastvideo_post', $row->parentid) : 0;
        if ($row->type === interactions::REPLY && !$row->parentid) {
            return;
        }
        $this->set_mapping('opencastvideo_post', $row->oldid, $DB->insert_record('opencastvideo_interactions', $row));
    }

    /**
     * Kinds of what learners write or mark.
     *
     * @return string[]
     */
    private function post_types(): array {
        return [interactions::QUESTION, interactions::REPLY, interactions::MOMENT];
    }

    /**
     * Support for a question.
     *
     * @param array $data
     */
    protected function process_opencastvideo_support($data): void {
        $this->vote($data, 'opencastvideo_post');
    }

    /**
     * A vote for a poll or a question.
     *
     * @param array $data
     * @param string $parent
     */
    private function vote(array $data, string $parent): void {
        global $DB;
        $row = $this->row($data, 'userid');
        $id = $row ? (int) $this->get_mappingid($parent, $this->get_old_parentid($parent)) : 0;
        if ($id && $row->userid) {
            $row->interactionid = $id;
            $DB->insert_record('opencastvideo_votes', $row);
        }
    }

    /**
     * A private note.
     *
     * @param array $data
     */
    protected function process_opencastvideo_note($data): void {
        global $DB;
        $row = $this->row($data, 'userid');
        if ($row && $row->userid) {
            $this->set_mapping('opencastvideo_note', $row->oldid, $DB->insert_record('opencastvideo_notes', $row), true);
        }
    }

    /**
     * What somebody has watched.
     *
     * @param array $data
     */
    protected function process_opencastvideo_progressrow($data): void {
        global $DB;
        $row = $this->row($data, 'userid');
        if ($row && $row->userid) {
            $row->percentwatched = max(0, min(100, (int) $row->percentwatched));
            $DB->insert_record('opencastvideo_analytics', $row);
        }
    }

    #[\Override]
    protected function after_execute() {
        global $DB;
        $this->add_related_files('mod_opencastvideo', 'intro', null);
        $this->add_related_files('mod_opencastvideo', 'note', 'opencastvideo_note');
        $record = $DB->get_record('opencastvideo', ['id' => $this->task->get_activityid()], '*', MUST_EXIST);
        if ($record->displaymode !== activity::MODE_HUB) {
            library::on_source_changed($record);
        }
    }
}
