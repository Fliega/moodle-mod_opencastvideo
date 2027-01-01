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

namespace mod_opencastvideo\backup;

use mod_opencastvideo\local\access;
use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\chapters;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\notes;
use mod_opencastvideo\local\progress;
use mod_opencastvideo\tests\fake_opencast;
use mod_opencastvideo\tests\testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\backup_opencastvideo_activity_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_opencastvideo_activity_structure_step::class)]
/**
 * Copies of a course keep the teaching material, and nobody gets a video this way that is not allowed.
 *
 * @covers     \backup_opencastvideo_activity_structure_step
 * @covers     \restore_opencastvideo_activity_structure_step
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class restore_test extends testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $activity = $this->activity(['name' => 'A & "B"', 'completionwatchpct' => 70, 'grade' => 10]);
        $event = library::get_event(fake_opencast::LECTURE);
        chapters::save($activity->id, $event, [['seconds' => 20, 'title' => 'Merge']]);
        $poll = (new interactions($activity, $this->login('teacher')))->save_poll($event, 0, 5, 'Clear?', ['Yes', 'No']);
        $anna = $this->login('anna');
        $posts = new interactions($activity, $anna);
        $posts->answer_poll((int) $poll->id, 1);
        $question = $posts->ask($event, 5, 'Why?');
        $ben = new interactions($activity, $this->login('ben'));
        $ben->toggle_support((int) $question->id);
        (new interactions($activity, $this->login('teacher')))->reply((int) $question->id, 'Because');
        (new notes($activity, $this->login('anna')))->add($event, 25, 'Mine', true);
        (new progress($activity, $anna))->report($event, 20, [0, 1]);
    }

    /**
     * Backs the course up and restores it into a new one.
     *
     * @param bool $people Whether data of people is included
     * @param int $userid Who restores
     * @return activity|null
     */
    private function copy(bool $people, int $userid): ?activity {
        global $DB;
        $admin = (int) get_admin()->id;
        $this->setAdminUser();
        $mode = \backup::MODE_GENERAL;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $mode,
            $admin
        );
        $backup->get_plan()->get_setting('users')->set_value($people);
        $backup->execute_plan();
        $file = $backup->get_results()['backup_destination'];
        $backup->destroy();
        $folder = \restore_controller::get_tempdir_name($this->course->id, $admin);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($folder));
        $target = \restore_dbops::create_new_course('Copy', 'copy' . $userid, $this->course->category);
        $this->getDataGenerator()->enrol_user($userid, $target, 'manager');
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $userid, \core\context\course::instance($target));
        $restore = new \restore_controller($folder, $target, \backup::INTERACTIVE_NO, $mode, $userid, \backup::TARGET_NEW_COURSE);
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        return activity::from_id((int) $DB->get_field('opencastvideo', 'id', ['course' => $target]));
    }

    /**
     * Rows of an activity by table.
     *
     * @param activity $activity
     * @return int[]
     */
    private static function counts(activity $activity): array {
        global $DB;
        $list = [];
        foreach (['chapters', 'interactions', 'notes', 'analytics'] as $table) {
            $list[$table] = $DB->count_records("opencastvideo_$table", ['opencastvideoid' => $activity->id]);
        }
        return $list;
    }

    /**
     * Everything is there, and replies and votes belong to the new rows.
     */
    public function test_with_people(): void {
        $copy = $this->copy(true, (int) get_admin()->id);
        $this->assertSame(['chapters' => 1, 'interactions' => 3, 'notes' => 1, 'analytics' => 1], self::counts($copy));
        $this->assertSame('A & "B"', $copy->record->name);
        $this->assertEquals([70, 10], [$copy->record->completionwatchpct, $copy->record->grade]);
        $question = (new interactions($copy, (int) get_admin()->id))->questions(fake_opencast::LECTURE)[0];
        $this->assertSame(1, $question['votes']);
        $this->assertSame('Because', $question['replies'][0]->content);
        $this->assertSame([0, 1], (new interactions($copy, (int) get_admin()->id))->polls(fake_opencast::LECTURE)[0]['counts']);
        $notes = new notes($copy, (int) $this->people['anna']->id);
        $this->assertNotNull($notes->image(array_values($notes->get())[0]));
    }

    /**
     * Without people only the material is copied.
     */
    public function test_without_people(): void {
        $copy = $this->copy(false, (int) get_admin()->id);
        $this->assertSame(['chapters' => 1, 'interactions' => 1, 'notes' => 0, 'analytics' => 0], self::counts($copy));
    }

    /**
     * Somebody who may not use the video gets the activity without it.
     */
    public function test_denied(): void {
        $other = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role(['archetype' => 'manager']);
        assign_capability('mod/opencastvideo:useanyvideo', CAP_PROHIBIT, $role, \core\context\system::instance(), true);
        role_assign($role, $other->id, \core\context\system::instance());
        $this->assertFalse((new access((int) $this->course->id, (int) $other->id))->is_unlimited());
        $copy = $this->copy(true, (int) $other->id);
        $this->assertSame('', (string) $copy->record->oceventid);
        $this->assertSame(['chapters' => 0, 'interactions' => 0, 'notes' => 0, 'analytics' => 0], self::counts($copy));
    }

    /**
     * On another site the video numbers can mean nothing. The activity comes without an error and says that the video is missing.
     */
    public function test_unknown_video(): void {
        global $DB;
        $DB->delete_records('opencastvideo_events');
        $this->server->events = [];
        $copy = $this->copy(true, (int) get_admin()->id);
        $this->assertSame(fake_opencast::LECTURE, $copy->record->oceventid);
        $this->assertSame(library::MISSING, library::event_of($copy, '')->status);
        $this->assertSame(['chapters' => 1, 'interactions' => 3, 'notes' => 1, 'analytics' => 1], self::counts($copy));
        $this->assertSame([], \mod_opencastvideo\local\search::run(get_course($copy->courseid), (int) get_admin()->id, 'merge'));
    }

    /**
     * A restore works while Opencast is down, and the video is learned later.
     */
    public function test_without_opencast(): void {
        global $DB;
        $DB->delete_records('opencastvideo_events');
        $this->server->status = 503;
        $copy = $this->copy(true, (int) get_admin()->id);
        $this->assertNull(library::event_of($copy, ''));
        $this->server->status = 0;
        library::refresh_event($copy->record->oceventid);
        $this->assertSame(library::READY, library::event_of($copy, '')->status);
    }
}
