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

namespace mod_opencastvideo\output;

use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\progress;
use mod_opencastvideo\tests\fake_opencast;
use mod_opencastvideo\tests\testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\output\hub::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\output\watch::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\output\studio::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\output\report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\output\player_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\output\renderer::class)]
/**
 * Pages show names as text, for each state of a video and each role.
 *
 * @covers     \mod_opencastvideo\output\hub
 * @covers     \mod_opencastvideo\output\watch
 * @covers     \mod_opencastvideo\output\studio
 * @covers     \mod_opencastvideo\output\report
 * @covers     \mod_opencastvideo\output\player_data
 * @covers     \mod_opencastvideo\output\renderer
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pages_test extends testcase {
    /**
     * Renders a page.
     *
     * @param \core\output\renderable $page
     * @return string
     */
    private function render(\core\output\renderable $page): string {
        global $PAGE;
        $PAGE->set_url('/mod/opencastvideo/view.php');
        $html = $PAGE->get_renderer('mod_opencastvideo')->render($page);
        $this->assertStringNotContainsString('<b>Ann</b>', $html);
        // The code for other pages is HTML inside of an attribute, so it is escaped twice.
        $text = preg_replace('/ data-code="[^"]*"/', '', $html);
        $this->assertStringNotContainsString('&amp;amp;', $text);
        // A text that is missing is shown as its name in double brackets.
        $this->assertDoesNotMatchRegularExpression('/\[\[[a-z]/', $html);
        return $html;
    }

    /**
     * Pages of an activity with odd names.
     */
    public function test_pages(): void {
        global $DB;
        $DB->set_field('user', 'firstname', '<b>Ann</b>', ['id' => $this->people['anna']->id]);
        $this->server->events[fake_opencast::LECTURE]['title'] = 'Lecture <b>Ann</b> & more';
        $activity = $this->activity(['name' => 'Name <b>Ann</b> & more']);
        $event = library::get_event(fake_opencast::LECTURE);
        $anna = $this->login('anna');
        (new interactions($activity, $anna))->ask($event, 5, '<b>Ann</b>');
        (new progress($activity, $anna))->report($event, 20, [0, 1]);
        $html = $this->render(new watch($activity, $event, $anna));
        $this->assertStringContainsString('Lecture &lt;b&gt;Ann&lt;/b&gt; &amp; more', $html);
        $this->assertStringContainsString('33', $this->render(new hub($this->course, $anna)));
        $teacher = $this->login('teacher');
        $this->render(new watch($activity, $event, $teacher));
        $this->render(new studio($activity, $event, $teacher));
        $report = $this->render(new report($activity, $event, $teacher));
        $this->assertStringContainsString('&lt;b&gt;Ann&lt;/b&gt;', $report);
    }

    /**
     * A guest link that has ended shows a page of its own.
     */
    public function test_guest_ended(): void {
        global $PAGE;
        $html = $PAGE->get_renderer('core')->render_from_template('mod_opencastvideo/guest', ['ended' => true]);
        $this->assertStringContainsString(get_string('guest_ended', 'mod_opencastvideo'), $html);
        $this->assertStringNotContainsString('data-config', $html);
    }

    /**
     * A video that is in a series and in an activity of its own counts once.
     */
    public function test_hub_total(): void {
        $this->activity();
        $anna = $this->login('anna');
        $data = (new hub($this->course, $anna))->export_for_template($GLOBALS['PAGE']->get_renderer('core'));
        $this->assertStringStartsWith('1 video,', $data['total']);
        $this->activity(['displaymode' => activity::MODE_SERIES]);
        $data = (new hub($this->course, $anna))->export_for_template($GLOBALS['PAGE']->get_renderer('core'));
        // The fourth video of the test server belongs to another series.
        $this->assertCount(2, $data['cards']);
        $this->assertStringStartsWith('3 videos', $data['total']);
    }

    /**
     * Activities without a video, with one in progress and with a missing one.
     */
    public function test_states(): void {
        global $DB;
        $empty = $this->activity(['oceventid' => '']);
        foreach (['teacher', 'anna'] as $name) {
            $id = $this->login($name);
            $this->render(new watch($empty, null, $id));
            if ($name === 'teacher') {
                $this->render(new studio($empty, null, $id));
                $this->render(new report($empty, null, $id));
            }
        }
        // Restored on another site, or deleted in Opencast before Moodle knew the recording.
        $DB->set_field('opencastvideo', 'oceventid', 'gone', ['id' => $empty->record->id]);
        $lost = activity::from_cmid((int) $empty->cm->id);
        foreach (['teacher' => 'lost_teacher', 'anna' => 'unavailable_text'] as $name => $key) {
            $html = $this->render(new watch($lost, null, $this->login($name)));
            $this->assertStringContainsString(get_string($key, 'mod_opencastvideo'), $html);
            $this->assertStringNotContainsString(get_string('empty_title', 'mod_opencastvideo'), $html);
        }
        $activity = $this->activity(['oceventid' => fake_opencast::PROCESSING]);
        $html = $this->render(new watch($activity, library::get_event(fake_opencast::PROCESSING), $this->login('anna')));
        $this->assertStringNotContainsString('data-action="play"', $html);
        $series = $this->activity(['displaymode' => activity::MODE_SERIES]);
        $events = library::events($series);
        $html = $this->render(new watch($series, reset($events), $this->login('anna')));
        $this->assertStringContainsString('Graphs &amp; trees', $html);
    }

    /**
     * Resetting a course deletes the data of people, deleting the activity deletes the rest.
     */
    public function test_reset_and_delete(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $activity = $this->activity(['grade' => 10]);
        $event = library::get_event(fake_opencast::LECTURE);
        (new interactions($activity, $this->login('teacher')))->save_poll($event, 0, 5, 'Clear?', ['Yes', 'No']);
        $posts = new interactions($activity, $this->login('anna'));
        $posts->ask($event, 5, 'Why?');
        (new progress($activity, (int) $this->people['anna']->id))->report($event, 20, [0, 1]);
        $this->setAdminUser();
        reset_course_userdata((object) ['courseid' => $this->course->id, 'id' => $this->course->id, 'reset_opencastvideo' => 1]);
        $this->assertSame(0, $DB->count_records('opencastvideo_analytics'));
        $this->assertSame(1, $DB->count_records('opencastvideo_interactions'));
        opencastvideo_delete_instance($activity->id);
        foreach (['', '_interactions', '_chapters', '_notes', '_analytics', '_tokens', '_votes', '_aicache'] as $table) {
            $this->assertSame(0, $DB->count_records("opencastvideo$table"), $table);
        }
    }
}
