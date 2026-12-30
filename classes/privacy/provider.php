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

namespace mod_opencastvideo\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\notes;

/**
 * What the plugin knows about people.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** Tables with the id of the activity, and their field with the person. */
    private const TABLES = [
        'opencastvideo_analytics' => 'userid',
        'opencastvideo_notes' => 'userid',
        'opencastvideo_interactions' => 'userid',
        'opencastvideo_uploads' => 'userid',
        'opencastvideo_aicache' => 'usermodified',
        'opencastvideo_tokens' => 'userid',
    ];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'opencastvideo_analytics' => ['userid', 'oceventid', 'lastposition', 'percentwatched', 'segments', 'timemodified'],
            'opencastvideo_notes' => ['userid', 'oceventid', 'seconds', 'content', 'timemodified'],
            'opencastvideo_interactions' => ['userid', 'oceventid', 'type', 'seconds', 'content', 'timecreated'],
            'opencastvideo_votes' => ['userid', 'interactionid', 'choice', 'timecreated'],
            'opencastvideo_uploads' => ['userid', 'title', 'presenter', 'status', 'timecreated'],
            'opencastvideo_tokens' => ['userid', 'type', 'label', 'uses', 'timeexpires', 'timelastused'],
            'opencastvideo_aicache' => ['usermodified', 'type', 'content', 'timemodified'],
            'opencastvideo_series' => ['userid', 'title', 'timecreated'],
        ];
        foreach ($tables as $table => $fields) {
            $names = array_map(static fn(string $field): string => "privacy:field:$field", $fields);
            $collection->add_database_table($table, array_combine($fields, $names), "privacy:$table");
        }
        $collection->add_external_location_link('opencast', [
            'title' => 'privacy:field:title',
            'presenter' => 'privacy:field:presenter',
            'recording' => 'privacy:field:recording',
            'ipaddress' => 'privacy:field:ipaddress',
        ], 'privacy:opencast');
        $collection->add_external_location_link('ai', ['captions' => 'privacy:field:captions'], 'privacy:ai');
        $collection->add_subsystem_link('core_files', [], 'privacy:files');
        $collection->add_subsystem_link('core_message', [], 'privacy:messages');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $modules = "SELECT ctx.id
                      FROM {context} ctx
                      JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                      JOIN {modules} m ON m.id = cm.module AND m.name = 'opencastvideo'";
        foreach (self::TABLES as $table => $field) {
            $sql = "$modules JOIN {{$table}} t ON t.opencastvideoid = cm.instance WHERE t.$field = :userid";
            $list->add_from_sql($sql, ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        }
        $list->add_from_sql(
            "$modules
               JOIN {opencastvideo_interactions} i ON i.opencastvideoid = cm.instance
               JOIN {opencastvideo_votes} v ON v.interactionid = i.id
              WHERE v.userid = :userid",
            ['level' => CONTEXT_MODULE, 'userid' => $userid]
        );
        // Podcast addresses, series and uploads without an activity belong to a course.
        foreach (['opencastvideo_tokens', 'opencastvideo_series', 'opencastvideo_uploads'] as $table) {
            $more = $table === 'opencastvideo_series' ? '' : 'AND t.opencastvideoid = 0';
            $list->add_from_sql(
                "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {{$table}} t ON t.course = ctx.instanceid
                  WHERE ctx.contextlevel = :level AND t.userid = :userid $more",
                ['level' => CONTEXT_COURSE, 'userid' => $userid]
            );
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \core\context\course) {
            foreach (['opencastvideo_tokens', 'opencastvideo_series', 'opencastvideo_uploads'] as $table) {
                $more = $table === 'opencastvideo_series' ? '' : 'AND opencastvideoid = 0';
                $userlist->add_from_sql('userid', "SELECT userid FROM {{$table}} WHERE course = ? $more", [$context->instanceid]);
            }
            return;
        }
        $id = self::activity_id($context);
        if (!$id) {
            return;
        }
        foreach (self::TABLES as $table => $field) {
            $userlist->add_from_sql('userid', "SELECT $field AS userid FROM {{$table}} WHERE opencastvideoid = ?", [$id]);
        }
        $userlist->add_from_sql(
            'userid',
            "SELECT v.userid
               FROM {opencastvideo_votes} v
               JOIN {opencastvideo_interactions} i ON i.id = v.interactionid
              WHERE i.opencastvideoid = ?",
            [$id]
        );
    }

    /**
     * Id of the activity of a context.
     *
     * @param \core\context $context
     * @return int 0 if it is the context of something else
     */
    private static function activity_id(\core\context $context): int {
        if (!$context instanceof \core\context\module) {
            return 0;
        }
        $cm = get_coursemodule_from_id('opencastvideo', $context->instanceid);
        return $cm ? (int) $cm->instance : 0;
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \core\context\course) {
                self::export_course($context, (int) $user->id);
                continue;
            }
            $id = self::activity_id($context);
            if (!$id) {
                continue;
            }
            $data = \core_privacy\local\request\helper::get_context_data($context, $user);
            writer::with_context($context)->export_data([], $data);
            \core_privacy\local\request\helper::export_context_files($context, $user);
            self::export_activity($context, $id, (int) $user->id);
        }
    }

    /**
     * Exports the data in an activity.
     *
     * @param \core\context $context
     * @param int $id Id of the activity
     * @param int $userid
     */
    private static function export_activity(\core\context $context, int $id, int $userid): void {
        global $DB;
        foreach (self::TABLES as $table => $field) {
            $rows = $DB->get_records($table, ['opencastvideoid' => $id, $field => $userid], 'id');
            self::write($context, $table, $rows);
            if ($table === 'opencastvideo_notes') {
                // The pictures lie beside the texts of the notes.
                $path = self::path($table);
                foreach (array_keys($rows) as $noteid) {
                    writer::with_context($context)->export_area_files($path, 'mod_opencastvideo', notes::FILEAREA, $noteid);
                }
            }
        }
        $votes = $DB->get_records_sql(
            "SELECT v.*, i.content
               FROM {opencastvideo_votes} v
               JOIN {opencastvideo_interactions} i ON i.id = v.interactionid
              WHERE i.opencastvideoid = :id AND v.userid = :userid
           ORDER BY v.id",
            ['id' => $id, 'userid' => $userid]
        );
        self::write($context, 'opencastvideo_votes', $votes);
    }

    /**
     * Exports the data in a course.
     *
     * @param \core\context $context
     * @param int $userid
     */
    private static function export_course(\core\context $context, int $userid): void {
        global $DB;
        $own = ['course' => $context->instanceid, 'userid' => $userid];
        self::write($context, 'opencastvideo_series', $DB->get_records('opencastvideo_series', $own, 'id'));
        foreach (['opencastvideo_tokens', 'opencastvideo_uploads'] as $table) {
            self::write($context, $table, $DB->get_records($table, $own + ['opencastvideoid' => 0], 'id'));
        }
    }

    /**
     * Writes rows into the export.
     *
     * @param \core\context $context
     * @param string $table
     * @param \stdClass[] $rows
     */
    private static function write(\core\context $context, string $table, array $rows): void {
        if (!$rows) {
            return;
        }
        $list = [];
        foreach ($rows as $row) {
            // The hash of a secret address is of no use to anybody.
            unset($row->tokenhash, $row->userid, $row->usermodified, $row->opencastvideoid, $row->course);
            foreach (get_object_vars($row) as $name => $value) {
                if (str_starts_with($name, 'time')) {
                    $row->$name = $value ? transform::datetime($value) : null;
                }
            }
            $list[] = $row;
        }
        writer::with_context($context)->export_data(self::path($table), (object) ['entries' => $list]);
    }

    /**
     * Folder of a table in the export.
     *
     * @param string $table
     * @return string[]
     */
    private static function path(string $table): array {
        return [get_string('pluginname', 'mod_opencastvideo'), get_string("privacy:$table", 'mod_opencastvideo')];
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\core\context $context): void {
        self::delete($context, null);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete($context, [(int) $contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete($userlist->get_context(), array_map('intval', $userlist->get_userids()));
    }

    /**
     * Deletes data of people.
     *
     * @param \core\context $context
     * @param int[]|null $users Null for everybody
     */
    private static function delete(\core\context $context, ?array $users): void {
        global $DB;
        if ($users === []) {
            return;
        }
        [$in, $params] = $users === null ? ['> 0', []] : $DB->get_in_or_equal($users, SQL_PARAMS_NAMED);
        if ($context instanceof \core\context\course) {
            $params['course'] = $context->instanceid;
            $DB->delete_records_select('opencastvideo_tokens', "course = :course AND opencastvideoid = 0 AND userid $in", $params);
            // The series is needed by the course, only the name of who has added it goes.
            $DB->set_field_select('opencastvideo_series', 'userid', 0, "course = :course AND userid $in", $params);
            $own = "course = :course AND opencastvideoid = 0 AND userid $in";
            $DB->set_field_select('opencastvideo_uploads', 'userid', 0, $own, $params);
            return;
        }
        $id = self::activity_id($context);
        if ($id) {
            self::delete_in_activity($context, $id, $in, $params + ['id' => $id]);
        }
    }

    /**
     * Deletes data of people in an activity.
     *
     * @param \core\context $context
     * @param int $id Id of the activity
     * @param string $in Condition for the people
     * @param array $params
     */
    private static function delete_in_activity(\core\context $context, int $id, string $in, array $params): void {
        global $DB;
        $DB->delete_records_select(
            'opencastvideo_votes',
            "userid $in AND interactionid IN (SELECT i.id FROM {opencastvideo_interactions} i WHERE i.opencastvideoid = :id)",
            $params
        );
        $where = "opencastvideoid = :id AND userid $in";
        $notes = $DB->get_fieldset_select('opencastvideo_notes', 'id', $where, $params);
        foreach ($notes as $noteid) {
            get_file_storage()->delete_area_files($context->id, 'mod_opencastvideo', notes::FILEAREA, $noteid);
        }
        foreach (['notes', 'analytics', 'tokens'] as $table) {
            $DB->delete_records_select("opencastvideo_$table", $where, $params);
        }
        self::delete_posts($id, $where, $params);
        // Polls, texts and recordings are teaching material. They stay without the name.
        $DB->set_field_select('opencastvideo_interactions', 'userid', 0, "$where AND type = 'poll'", $params);
        $DB->set_field_select('opencastvideo_uploads', 'userid', 0, $where, $params);
        $DB->set_field_select('opencastvideo_aicache', 'usermodified', 0, "opencastvideoid = :id AND usermodified $in", $params);
    }

    /**
     * Deletes questions, replies and key moments.
     *
     * A question that others have answered loses its text and its name, so that their replies keep their place.
     *
     * @param int $id Id of the activity
     * @param string $where Condition for the rows of the people
     * @param array $params
     */
    private static function delete_posts(int $id, string $where, array $params): void {
        global $DB;
        $DB->delete_records_select('opencastvideo_interactions', "$where AND type IN ('reply', 'moment')", $params);
        $questions = $DB->get_fieldset_select('opencastvideo_interactions', 'id', "$where AND type = 'question'", $params);
        foreach ($questions as $question) {
            if ($DB->record_exists('opencastvideo_interactions', ['parentid' => $question, 'type' => interactions::REPLY])) {
                $row = ['id' => $question, 'userid' => 0, 'content' => get_string('question_deleted', 'mod_opencastvideo')];
                $DB->update_record('opencastvideo_interactions', $row);
            } else {
                $DB->delete_records('opencastvideo_votes', ['interactionid' => $question]);
                $DB->delete_records('opencastvideo_interactions', ['id' => $question, 'opencastvideoid' => $id]);
            }
        }
    }
}
