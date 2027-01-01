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

use mod_opencastvideo\tests\fake_opencast;
use mod_opencastvideo\tests\testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\progress::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\segments::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\grades::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\analytics::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\completion\custom_completion::class)]
/**
 * Watching is counted once per part, and it cannot be faked with a single request.
 *
 * @covers     \mod_opencastvideo\local\progress
 * @covers     \mod_opencastvideo\local\segments
 * @covers     \mod_opencastvideo\local\grades
 * @covers     \mod_opencastvideo\local\analytics
 * @covers     \mod_opencastvideo\completion\custom_completion
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class progress_test extends testcase {
    /**
     * Counts of the parts are kept in a short text.
     */
    public function test_segments(): void {
        $segments = new segments('', 45);
        $segments->add([0, 1, 1, 4, 99, -1]);
        $this->assertSame(60, $segments->percent());
        $this->assertSame('12001', (string) $segments);
        $again = new segments('z2?01', 45);
        $again->add([0]);
        $this->assertSame('z2001', (string) $again);
        $this->assertSame(0, (new segments('111', 0))->percent());
        $this->assertSame(8640, segments::size(10 * DAYSECS));
    }

    /**
     * Only what fits into the time is accepted. Percent never goes down.
     */
    public function test_report(): void {
        $activity = $this->activity();
        $event = library::get_event(fake_opencast::LECTURE);
        $clock = $this->mock_clock_with_incrementing(2000000);
        $progress = new progress($activity, $this->login('anna'));
        $this->assertSame(66, $progress->report($event, 12, [0, 1, 2, 3, 4, 5]));
        $clock->bump(20);
        $this->assertSame(100, $progress->report($event, 99999, [3, 4, 5]));
        $row = $progress->row($event->oceventid);
        $this->assertSame([60, 100], [(int) $row->lastposition, (int) $row->percentwatched]);
        $event->duration = 120;
        $this->assertSame(100, $progress->report($event, 1, []));
        $this->assertSame(100, $progress->percent());
    }

    /**
     * Completion and the grade follow the watched share.
     */
    public function test_completion_and_grade(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $activity = $this->activity(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionwatchpct' => 80, 'grade' => 50]);
        $clock = $this->mock_clock_with_incrementing(2000000);
        $anna = $this->login('anna');
        $event = library::get_event(fake_opencast::LECTURE);
        $progress = new progress($activity, $anna);
        $completion = new \completion_info($this->course);
        $progress->report($event, 30, [0, 1, 2]);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($activity->cm, false, $anna)->completionstate);
        $clock->bump(60);
        // Who has watched as much as the teacher asks for gets the full grade.
        $progress->report($event, 60, [3, 4]);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($activity->cm, false, $anna)->completionstate);
        $grades = grade_get_grades($this->course->id, 'mod', 'opencastvideo', $activity->id, $anna);
        $this->assertEqualsWithDelta(50, (float) $grades->items[0]->grades[$anna]->grade, 0.01);
        $rule = new \mod_opencastvideo\completion\custom_completion($activity->cm, $anna);
        $this->assertStringContainsString('80', $rule->get_custom_rule_descriptions()['completionwatchpct']);
    }

    /**
     * Teachers see their groups, and learners see a curve only when it says nothing about a single person.
     */
    public function test_analytics(): void {
        $activity = $this->activity(['groupmode' => SEPARATEGROUPS]);
        $event = library::get_event(fake_opencast::LECTURE);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        foreach (['tutor', 'anna'] as $name) {
            groups_add_member($group, $this->people[$name]);
        }
        foreach (['anna' => [0, 1, 2], 'ben' => [0]] as $name => $pieces) {
            (new progress($activity, (int) $this->people[$name]->id))->report($event, 10, $pieces);
        }
        (new progress($activity, (int) $this->people['teacher']->id))->report($event, 10, [0, 1]);
        $all = new analytics($activity, $this->login('teacher'));
        $this->assertSame(2, $all->count_learners());
        $this->assertSame([2, 1, 1, 0, 0, 0], $all->curves($event)['viewers']);
        $own = new analytics($activity, $this->login('tutor'));
        $this->assertSame(1, $own->count_learners());
        $this->assertSame([1, 1, 1, 0, 0, 0], $own->curves($event)['viewers']);
        $this->assertSame(['Anna'], array_column($own->rows($event->oceventid), 'firstname'));
        $this->assertSame([], analytics::class_curve($activity, $event));
        // A tutor without a group sees nobody, not everybody.
        groups_remove_member($group, $this->people['tutor']);
        $this->assertSame(0, (new analytics($activity, $this->login('tutor')))->count_learners());
    }

    /**
     * At double speed the first report has four pieces, and all of them count.
     */
    public function test_double_speed(): void {
        $progress = new progress($this->activity(), $this->login('anna'));
        $clock = $this->mock_clock_with_frozen(2000000);
        $event = library::get_event(fake_opencast::LECTURE);
        $this->assertSame(66, $progress->report($event, 40, [0, 1, 2, 3]));
        $clock->bump(10);
        $this->assertSame(100, $progress->report($event, 60, [4, 5]));
    }

    /**
     * Many reports in a row, from several tabs or a script, do not add up to a video that nobody has watched.
     */
    public function test_reports_in_a_row(): void {
        $progress = new progress($this->activity(), $this->login('anna'));
        $clock = $this->mock_clock_with_frozen(2000000);
        $event = library::get_event(fake_opencast::LECTURE);
        $event->duration = 6000;
        for ($i = 0; $i < 600; $i += 3) {
            $progress->report($event, $i * 10, [$i, $i + 1, $i + 2]);
        }
        $this->assertSame(0, $progress->report($event, 0, []));
        // Watched parts can be watched again at any time, and the rest follows with the time.
        $clock->bump(20);
        $progress->report($event, 60, [0, 5, 6]);
        $counts = (new segments($progress->row($event->oceventid)->segments, 6000))->counts();
        $this->assertSame([2, 1, 1, 1, 0, 1, 1, 0], array_slice($counts, 0, 8));
    }

    /**
     * Pieces that are not in the video, and videos of unknown or absurd length.
     */
    public function test_strange_lengths(): void {
        global $DB;
        $activity = $this->activity();
        $progress = new progress($activity, $this->login('anna'));
        $event = library::get_event(fake_opencast::LECTURE);
        $event->duration = 0;
        $this->assertSame(0, $progress->report($event, 500, [0, -1, 99999999]));
        $this->assertSame(0, (int) $progress->row($event->oceventid)->lastposition);
        $DB->set_field('opencastvideo_events', 'duration', 0, ['oceventid' => $event->oceventid]);
        $this->assertSame(0, $progress->percent());
        $event->duration = 40 * HOURSECS;
        $this->assertSame(0, $progress->report($event, 39 * HOURSECS, [13999]));
        $row = $progress->row($event->oceventid);
        $this->assertSame(39 * HOURSECS, (int) $row->lastposition);
        $this->assertSame(segments::MAX_DURATION / segments::LENGTH, strlen($row->segments));
    }

    /**
     * Progress is saved while Opencast is down.
     */
    public function test_without_opencast(): void {
        $activity = $this->activity();
        $anna = $this->login('anna');
        $this->server->status = 503;
        $_POST['sesskey'] = sesskey();
        $answer = \mod_opencastvideo\external\player::save_progress((int) $activity->cm->id, fake_opencast::LECTURE, 30, [0, 1, 2]);
        $this->assertSame(50, (int) $answer['overall']);
        $this->assertSame(50, (int) (new progress($activity, $anna))->row(fake_opencast::LECTURE)->percentwatched);
    }
}
