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
 * Callbacks of Opencast Video.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\grades;
use mod_opencastvideo\local\library;

/**
 * What the activity supports.
 *
 * @param string $feature
 * @return bool|string|null Null if it is unknown
 */
function opencastvideo_supports(string $feature): bool|string|null {
    return match ($feature) {
        FEATURE_GROUPS, FEATURE_GROUPINGS, FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_BACKUP_MOODLE2,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES, FEATURE_GRADE_HAS_GRADE => true,
        FEATURE_GRADE_OUTCOMES => false,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_CONTENT,
        default => null,
    };
}

/**
 * Adds an activity.
 *
 * @param \stdClass $data
 * @param \mod_opencastvideo_mod_form|null $mform
 * @return int Id
 */
function opencastvideo_add_instance(\stdClass $data, $mform = null): int {
    global $DB;
    $data->timecreated = $data->timemodified = \core\di::get(\core\clock::class)->time();
    $data = opencastvideo_clean_source($data);
    $data->id = $DB->insert_record('opencastvideo', $data);
    library::on_source_changed($data);
    opencastvideo_grade_item_update($data);
    return $data->id;
}

/**
 * Changes an activity.
 *
 * @param \stdClass $data
 * @param \mod_opencastvideo_mod_form|null $mform
 * @return bool
 */
function opencastvideo_update_instance(\stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = \core\di::get(\core\clock::class)->time();
    $data = opencastvideo_clean_source($data);
    // A new period starts with a new notice.
    if ((int) $DB->get_field('opencastvideo', 'retentiondays', ['id' => $data->id]) !== (int) ($data->retentiondays ?? -1)) {
        $data->retentionstate = 0;
        $data->retentionnotified = 0;
    }
    $DB->update_record('opencastvideo', $data);
    library::on_source_changed($data);
    opencastvideo_update_grades($DB->get_record('opencastvideo', ['id' => $data->id], '*', MUST_EXIST));
    return true;
}

/**
 * Keeps only the id that belongs to the kind of the activity.
 *
 * @param \stdClass $data
 * @return \stdClass
 */
function opencastvideo_clean_source(\stdClass $data): \stdClass {
    $modes = [activity::MODE_SINGLE, activity::MODE_SERIES, activity::MODE_HUB];
    if (!in_array($data->displaymode ?? '', $modes, true)) {
        $data->displaymode = activity::MODE_SINGLE;
    }
    $data->oceventid = $data->displaymode === activity::MODE_SINGLE ? (trim((string) ($data->oceventid ?? '')) ?: null) : null;
    $data->ocseriesid = $data->displaymode === activity::MODE_SERIES ? (trim((string) ($data->ocseriesid ?? '')) ?: null) : null;
    if ($data->displaymode === activity::MODE_HUB) {
        // The hub shows videos of other activities, which have their own grade and condition.
        $data->grade = 0;
        $data->completionwatchpct = 0;
    }
    return $data;
}

/**
 * Deletes an activity with everything that belongs to it. The recording in Opencast stays.
 *
 * @param int $id
 * @return bool
 */
function opencastvideo_delete_instance(int $id): bool {
    global $DB;
    $record = $DB->get_record('opencastvideo', ['id' => $id]);
    if (!$record) {
        return false;
    }
    activity::delete_user_data($id);
    $DB->delete_records_select(
        'opencastvideo_votes',
        'interactionid IN (SELECT i.id FROM {opencastvideo_interactions} i WHERE i.opencastvideoid = ?)',
        [$id]
    );
    foreach (['interactions', 'chapters', 'tokens', 'aicache'] as $table) {
        $DB->delete_records('opencastvideo_' . $table, ['opencastvideoid' => $id]);
    }
    // Uploads go on, because the recording belongs to the course.
    $DB->set_field('opencastvideo_uploads', 'opencastvideoid', 0, ['opencastvideoid' => $id]);
    opencastvideo_grade_item_delete($record);
    $DB->delete_records('opencastvideo', ['id' => $id]);
    return true;
}

/**
 * Data for the course page and for completion.
 *
 * @param \stdClass $coursemodule
 * @return \cached_cm_info|false
 */
function opencastvideo_get_coursemodule_info(\stdClass $coursemodule): \cached_cm_info|false {
    global $DB;
    $record = $DB->get_record('opencastvideo', ['id' => $coursemodule->instance]);
    if (!$record) {
        return false;
    }
    $info = new \cached_cm_info();
    $info->name = $record->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('opencastvideo', $record, $coursemodule->id, false);
    }
    if ((int) $coursemodule->completion === COMPLETION_TRACKING_AUTOMATIC && $record->completionwatchpct) {
        $info->customdata['customcompletionrules']['completionwatchpct'] = (int) $record->completionwatchpct;
    }
    return $info;
}

/**
 * Creates or changes the grade item, and stores grades.
 *
 * @param \stdClass $record Row of the activity
 * @param array|string|null $grades Grades by user, or "reset"
 * @return int Result of the gradebook
 */
function opencastvideo_grade_item_update(\stdClass $record, $grades = null): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $item = ['itemname' => $record->name, 'gradetype' => GRADE_TYPE_NONE];
    if (isset($record->cmidnumber)) {
        $item['idnumber'] = $record->cmidnumber;
    }
    $grade = (int) ($record->grade ?? 0);
    if ($grade > 0) {
        $item = ['gradetype' => GRADE_TYPE_VALUE, 'grademax' => $grade, 'grademin' => 0] + $item;
    }
    if ($grades === 'reset') {
        $item['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/opencastvideo', $record->course, 'mod', 'opencastvideo', $record->id, 0, $grades, $item);
}

/**
 * Deletes the grade item.
 *
 * @param \stdClass $record Row of the activity
 * @return int Result of the gradebook
 */
function opencastvideo_grade_item_delete(\stdClass $record): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $deleted = ['deleted' => 1];
    return grade_update('mod/opencastvideo', $record->course, 'mod', 'opencastvideo', $record->id, 0, null, $deleted);
}

/**
 * Sends the grades of one person or of everybody to the gradebook.
 *
 * @param \stdClass $record Row of the activity
 * @param int $userid 0 for everybody
 * @param bool $nullifnone Whether a person without a result gets an empty grade
 */
function opencastvideo_update_grades(\stdClass $record, int $userid = 0, bool $nullifnone = true): void {
    $grades = grades::for_gradebook($record, $userid);
    if (!$grades && $userid && $nullifnone) {
        $grades = [$userid => (object) ['userid' => $userid, 'rawgrade' => null]];
    }
    opencastvideo_grade_item_update($record, $grades ?: null);
}

/**
 * Pages of the activity in its menu.
 *
 * @param \settings_navigation $settings
 * @param \navigation_node $node
 */
function opencastvideo_extend_settings_navigation(\settings_navigation $settings, \navigation_node $node): void {
    $cm = $settings->get_page()->cm;
    if (!$cm) {
        return;
    }
    $pages = [
        'studio' => ['mod/opencastvideo:manage', 'mod/opencastvideo:upload'],
        'report' => ['mod/opencastvideo:viewanalytics'],
    ];
    foreach ($pages as $page => $capabilities) {
        if (has_any_capability($capabilities, $cm->context)) {
            $url = new \moodle_url("/mod/opencastvideo/$page.php", ['id' => $cm->id]);
            $text = get_string($page, 'mod_opencastvideo');
            $node->add($text, $url, \navigation_node::TYPE_SETTING, null, 'mod_opencastvideo_' . $page);
        }
    }
}

/**
 * Sends an image of a note to the person who took it.
 *
 * @param \stdClass $course
 * @param \stdClass $cm
 * @param \core\context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool False if there is no such file
 */
function opencastvideo_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool {
    global $DB, $USER;
    if ($context->contextlevel !== CONTEXT_MODULE || $filearea !== \mod_opencastvideo\local\notes::FILEAREA) {
        return false;
    }
    require_course_login($course, true, $cm);
    require_capability('mod/opencastvideo:view', $context);
    $noteid = (int) array_shift($args);
    // Notes are private, for teachers and administrators too.
    $own = ['id' => $noteid, 'userid' => $USER->id, 'opencastvideoid' => $cm->instance];
    if (!$DB->record_exists('opencastvideo_notes', $own)) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'mod_opencastvideo', $filearea, $noteid, '/', (string) array_pop($args));
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, DAYSECS, 0, $forcedownload, ['cacheability' => 'private'] + $options);
}

/**
 * Fields for the course reset.
 *
 * @param \MoodleQuickForm $mform
 */
function opencastvideo_reset_course_form_definition(\MoodleQuickForm $mform): void {
    $mform->addElement('header', 'opencastvideoheader', get_string('modulenameplural', 'mod_opencastvideo'));
    $mform->addElement('advcheckbox', 'reset_opencastvideo', get_string('resetdata', 'mod_opencastvideo'));
}

/**
 * Defaults for the course reset.
 *
 * @param \stdClass $course
 * @return array
 */
function opencastvideo_reset_course_form_defaults(\stdClass $course): array {
    return ['reset_opencastvideo' => 1];
}

/**
 * Deletes the data of learners.
 *
 * @param \stdClass $data
 * @return array[] What was done
 */
function opencastvideo_reset_userdata(\stdClass $data): array {
    global $DB;
    if (empty($data->reset_opencastvideo)) {
        return [];
    }
    foreach ($DB->get_records('opencastvideo', ['course' => $data->courseid]) as $record) {
        activity::delete_user_data((int) $record->id);
        if (empty($data->reset_gradebook_grades)) {
            opencastvideo_grade_item_update($record, 'reset');
        }
    }
    $DB->delete_records('opencastvideo_tokens', ['course' => $data->courseid]);
    // The dates of the course are new, so the time to keep recordings starts again.
    $DB->set_field('opencastvideo', 'retentionstate', 0, ['course' => $data->courseid]);
    $DB->set_field('opencastvideo', 'retentionnotified', 0, ['course' => $data->courseid]);
    return [[
        'component' => get_string('modulenameplural', 'mod_opencastvideo'),
        'item' => get_string('resetdata', 'mod_opencastvideo'),
        'error' => false,
    ]];
}
