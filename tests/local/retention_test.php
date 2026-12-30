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

namespace mod_opencastvideo\local;

use mod_opencastvideo\tests\testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\retention::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\task\retention::class)]
/**
 * Recordings go away after the course, but never without a notice.
 *
 * @covers     \mod_opencastvideo\local\retention
 * @covers     \mod_opencastvideo\task\retention
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class retention_test extends testcase {
    /** @var int End of the course */
    private const END = 2000000000;

    /**
     * Runs the task at a time.
     *
     * @param int $days After the end of the course
     */
    private function run_at(int $days): void {
        $this->mock_clock_with_frozen(self::END + $days * DAYSECS);
        ob_start();
        (new \mod_opencastvideo\task\retention())->execute();
        ob_end_clean();
    }

    /**
     * Notice first, then the activity is hidden, and a longer course starts everything again.
     */
    public function test_hide(): void {
        global $DB;
        set_config('retentiondays', 30, 'mod_opencastvideo');
        set_config('retentionaction', retention::ACTION_HIDE, 'mod_opencastvideo');
        $DB->set_field('course', 'enddate', self::END, ['id' => $this->course->id]);
        $activity = $this->activity();
        $kept = $this->activity(['retentiondays' => 0]);
        $sink = $this->redirectMessages();
        $this->run_at(22);
        $this->assertCount(0, $sink->get_messages());
        $this->run_at(24);
        $this->assertSame([$this->people['teacher']->id], array_unique(array_column($sink->get_messages(), 'useridto')));
        $this->run_at(25);
        $this->run_at(30);
        $this->assertCount(1, $sink->get_messages());
        $this->assertEquals(1, $DB->get_field('course_modules', 'visible', ['id' => $activity->cm->id]));
        $this->run_at(31);
        $this->assertEquals(0, $DB->get_field('course_modules', 'visible', ['id' => $activity->cm->id]));
        $this->assertEquals(1, $DB->get_field('course_modules', 'visible', ['id' => $kept->cm->id]));
        $this->assertArrayNotHasKey('/api/workflows', $this->server->posts);
        $DB->set_field('course', 'enddate', self::END + YEARSECS, ['id' => $this->course->id]);
        $this->run_at(32);
        $this->assertEquals(0, $DB->get_field('opencastvideo', 'retentionstate', ['id' => $activity->id]));
    }

    /**
     * Nobody loses a recording without notice because the activity is hidden, or because no teacher is left.
     */
    public function test_notice_for_hidden_activity(): void {
        global $DB;
        set_config('retentiondays', 30, 'mod_opencastvideo');
        set_config('retentionaction', retention::ACTION_RETRACT, 'mod_opencastvideo');
        $DB->set_field('course', 'enddate', self::END, ['id' => $this->course->id]);
        $this->activity(['visible' => 0]);
        $sink = $this->redirectMessages();
        $this->run_at(24);
        $this->assertSame([$this->people['teacher']->id], array_column($sink->get_messages(), 'useridto'));
        $sink->clear();
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->people['teacher']->id]);
        $this->activity(['name' => 'Left alone', 'visible' => 0]);
        $this->run_at(24);
        $this->assertSame([get_admin()->id], array_column($sink->get_messages(), 'useridto'));
    }

    /**
     * The recording is taken back in Opencast only when the last activity ends.
     */
    public function test_retract(): void {
        global $DB;
        set_config('retentiondays', 1, 'mod_opencastvideo');
        set_config('retentionaction', retention::ACTION_RETRACT, 'mod_opencastvideo');
        $DB->set_field('course', 'enddate', self::END, ['id' => $this->course->id]);
        $this->activity();
        $other = $this->activity(['retentiondays' => 0]);
        $this->redirectMessages();
        $this->run_at(0);
        $this->run_at(8);
        $this->assertArrayNotHasKey('/api/workflows', $this->server->posts);
        $DB->set_field('opencastvideo', 'retentionstate', 1, ['id' => $other->id]);
        $this->activity(['name' => 'Last']);
        $this->run_at(9);
        $this->run_at(17);
        $this->assertSame('retract', $this->server->posts['/api/workflows'][0]['workflow_definition_identifier']);
    }
}
