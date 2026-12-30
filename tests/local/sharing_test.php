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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\tokens::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\podcast::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\search::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\gate::class)]
/**
 * Links without a login end when they should, and searches show only what somebody may open.
 *
 * @covers     \mod_opencastvideo\local\tokens
 * @covers     \mod_opencastvideo\local\podcast
 * @covers     \mod_opencastvideo\local\search
 * @covers     \mod_opencastvideo\local\gate
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sharing_test extends testcase {
    /**
     * Secret of an address.
     *
     * @param \core\url $url
     * @return string
     */
    private static function secret(\core\url $url): string {
        return $url->get_param('token');
    }

    /**
     * A guest link depends on the time, the settings and the person who made it.
     */
    public function test_guest_link(): void {
        global $DB;
        set_config('guestlinks', 1, 'mod_opencastvideo');
        set_config('guestmaxdays', 10, 'mod_opencastvideo');
        $clock = $this->mock_clock_with_frozen(2000000);
        $activity = $this->activity();
        $event = library::get_event(fake_opencast::LECTURE);
        $teacher = $this->login('teacher');
        $secret = self::secret(tokens::create_guest($activity, $event, $teacher, 'Speaker', 99));
        $row = $DB->get_record('opencastvideo_tokens', []);
        $this->assertEquals(2000000 + 10 * DAYSECS, $row->timeexpires);
        $this->assertStringNotContainsString($secret, json_encode($row));
        $this->assertSame($event->oceventid, tokens::open_guest($secret)['event']->oceventid);
        $this->assertNull(tokens::open_guest(str_repeat('0', 64)));
        $this->assertNull(tokens::open_guest($row->tokenhash));

        set_config('guestlinks', 0, 'mod_opencastvideo');
        $this->assertNull(tokens::open_guest($secret));
        set_config('guestlinks', 1, 'mod_opencastvideo');
        set_coursemodule_visible($activity->cm->id, 0);
        $this->assertNull(tokens::open_guest($secret));
        set_coursemodule_visible($activity->cm->id, 1);
        $this->assertNotNull(tokens::open_guest($secret));
        $this->setUser(null);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $teacher]);
        $this->assertNull(tokens::open_guest($secret));
        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, ['userid' => $teacher]);
        $this->assertNotNull(tokens::open_guest($secret));
        role_unassign_all(['userid' => $teacher]);
        $this->assertNull(tokens::open_guest($secret));
        $this->setAdminUser();
        $second = self::secret(tokens::create_guest($activity, $event, (int) get_admin()->id, 'B', 2));
        $clock->bump(2 * DAYSECS + 1);
        $this->assertNull(tokens::open_guest($second));
    }

    /**
     * Learners cannot share.
     */
    public function test_guest_link_needs_right(): void {
        set_config('guestlinks', 1, 'mod_opencastvideo');
        $activity = $this->activity();
        $this->expectException(\required_capability_exception::class);
        tokens::create_guest($activity, library::get_event(fake_opencast::LECTURE), $this->login('anna'), 'A', 1);
    }

    /**
     * A podcast has the videos somebody can open now, and it ends with the enrolment.
     */
    public function test_podcast(): void {
        set_config('podcasts', 1, 'mod_opencastvideo');
        $this->activity(['name' => 'Lecture A & B']);
        $this->activity(['name' => 'Hidden', 'oceventid' => fake_opencast::SECOND, 'visible' => 0]);
        $this->activity(['name' => 'Not wanted', 'oceventid' => fake_opencast::SECOND, 'enablepodcast' => 0]);
        $anna = $this->login('anna');
        $old = self::secret(tokens::create_podcast((int) $this->course->id, $anna));
        $secret = self::secret(tokens::create_podcast((int) $this->course->id, $anna));
        $this->assertNull(tokens::open_podcast($old));
        $open = tokens::open_podcast($secret);
        $this->assertSame($anna, (int) $open['user']->id);
        $podcast = new podcast($open['course'], $anna, $secret);
        $xml = $podcast->xml();
        $feed = simplexml_load_string($xml);
        $this->assertCount(1, $feed->channel->item);
        $this->assertStringContainsString('Sorting lists', $xml);
        $this->assertStringNotContainsString('Graphs', $xml);
        // Podcast apps skip files whose type is not what the feed says.
        $audio = manifest::audio(library::episode(fake_opencast::LECTURE));
        $this->assertSame($audio['type'], (string) $feed->channel->item->enclosure['type']);
        enrol_get_plugin('manual')->unenrol_user(
            array_values(enrol_get_instances($this->course->id, true))[0],
            $anna
        );
        $this->assertNull(tokens::open_podcast($secret));
    }

    /**
     * Words are found in titles, captions, slides and chapters, but not in hidden activities.
     */
    public function test_search(): void {
        $activity = $this->activity(['name' => 'First']);
        $this->activity(['name' => 'Second', 'oceventid' => fake_opencast::SECOND, 'visible' => 0]);
        $event = library::get_event(fake_opencast::LECTURE);
        index::ensure($event);
        index::ensure(library::get_event(fake_opencast::SECOND));
        chapters::save($activity->id, $event, [['seconds' => 20, 'title' => 'Merge in detail']]);
        $anna = $this->login('anna');
        $hits = search::run($this->course, $anna, 'MERGE');
        $this->assertEqualsCanonicalizing(
            ['chapter', 'caption', 'caption', 'slide'],
            array_column($hits, 'type')
        );
        $this->assertSame([], search::run($this->course, $anna, 'graphs'));
        $this->assertNotSame([], search::run($this->course, $this->login('teacher'), 'graphs'));
        $this->assertSame([], search::run($this->course, $anna, '%'));
        $this->assertCount(1, search::run($this->course, $anna, 'splits halves'));
    }
}
