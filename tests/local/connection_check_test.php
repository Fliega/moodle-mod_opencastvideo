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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\connection_check::class)]
/**
 * Tests of the connection check for administrators.
 *
 * @covers     \mod_opencastvideo\local\connection_check
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class connection_check_test extends testcase {
    /**
     * Each fault has a sentence that names it, and the password is never shown.
     *
     * @dataProvider faults
     * @param int $status Answer of Opencast
     * @param string $key Expected text
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('faults')]
    public function test_faults(int $status, string $key): void {
        $this->server->status = $status;
        $results = \core\di::get(connection_check::class)->run();
        $last = end($results);
        $this->assertSame(connection_check::ERROR, $last['status']);
        $a = $key === 'check_failed' ? get_string('error_opencastdown', 'mod_opencastvideo') : null;
        $this->assertSame(get_string($key, 'mod_opencastvideo', $a), $last['text']);
        $this->assertStringNotContainsString(get_config('mod_opencastvideo', 'apipassword'), json_encode($results));
    }

    /**
     * Answers of Opencast.
     *
     * @return array[]
     */
    public static function faults(): array {
        return ['wrong password' => [401, 'check_login'], 'down' => [503, 'check_failed']];
    }

    /**
     * Without an account nothing is asked.
     */
    public function test_not_configured(): void {
        $this->connect(['apipassword' => '']);
        $results = \core\di::get(connection_check::class)->run();
        $this->assertSame([get_string('check_notconfigured', 'mod_opencastvideo')], array_column($results, 'text'));
        $this->assertSame([], $this->server->requests);
    }
}
