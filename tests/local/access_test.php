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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\sources::class)]
/**
 * Teachers use the series of their own courses, not every recording of the institution.
 *
 * @covers     \mod_opencastvideo\local\access
 * @covers     \mod_opencastvideo\local\sources
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class access_test extends testcase {
    /**
     * Rules for series and videos.
     */
    public function test_series_and_videos(): void {
        $teacher = $this->login('teacher');
        $access = new access($this->course->id, $teacher);
        $this->assertFalse($access->can_use_series(fake_opencast::SERIES));
        $this->assertFalse($access->can_use_event(fake_opencast::LECTURE));
        access::remember_series($this->course->id, fake_opencast::SERIES, 'Algorithms', $teacher);
        access::remember_series($this->course->id, fake_opencast::SERIES, 'Algorithms 2', $teacher);
        $this->assertSame([fake_opencast::SERIES => 'Algorithms 2'], $access->own_series());
        $this->assertTrue($access->can_use_event(fake_opencast::LECTURE));
        $this->assertFalse($access->can_use_event(fake_opencast::FOREIGN));
        $this->assertFalse($access->can_use_event(''));
        $this->assertFalse($access->can_use_event('../../info/me'));
        // The series of a course does not help somebody who learns there.
        $this->assertFalse((new access($this->course->id, $this->login('anna')))->can_use_series(fake_opencast::SERIES));
        $this->setAdminUser();
        $this->assertTrue((new access($this->course->id, get_admin()->id))->can_use_series(fake_opencast::FOREIGN_SERIES));
    }

    /**
     * A right in Opencast counts, if the site uses it.
     */
    public function test_role_in_opencast(): void {
        $teacher = $this->login('teacher');
        $role = 'ROLE_USER_' . strtoupper($this->people['teacher']->username);
        $this->server->acl[fake_opencast::FOREIGN_SERIES] = [
            ['allow' => true, 'action' => 'read', 'role' => $role],
            ['allow' => false, 'action' => 'write', 'role' => $role],
        ];
        $this->assertFalse((new access($this->course->id, $teacher))->can_use_series(fake_opencast::FOREIGN_SERIES));
        $this->connect(['userrole' => 'ROLE_USER_{USERNAME}']);
        $this->assertFalse((new access($this->course->id, $teacher))->can_use_series(fake_opencast::FOREIGN_SERIES));
        $this->server->acl[fake_opencast::FOREIGN_SERIES][] = ['allow' => true, 'action' => 'write', 'role' => $role];
        $this->assertTrue((new access($this->course->id, $teacher))->can_use_series(fake_opencast::FOREIGN_SERIES));
    }

    /**
     * The form offers what may be used, and nothing else.
     */
    public function test_choices(): void {
        $teacher = $this->login('teacher');
        $sources = new sources($this->course->id, $teacher);
        $this->assertSame([], $sources->series(''));
        $this->assertSame([], $sources->events(''));
        access::remember_series($this->course->id, fake_opencast::SERIES, 'Algorithms', $teacher);
        $sources = new sources($this->course->id, $teacher);
        $this->assertSame([fake_opencast::SERIES], array_column($sources->series('algo'), 'value'));
        $found = array_column($sources->events('sort'), 'value');
        $this->assertSame([fake_opencast::LECTURE], $found);
        $this->assertNotContains(fake_opencast::FOREIGN, array_column($sources->events(''), 'value'));
        $this->setAdminUser();
        $all = new sources($this->course->id, get_admin()->id);
        $this->assertContains(fake_opencast::FOREIGN, array_column($all->events('meeting'), 'value'));
    }
}
