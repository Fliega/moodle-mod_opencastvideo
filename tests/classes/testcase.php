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

namespace mod_opencastvideo\tests;

use mod_opencastvideo\local\activity;
use mod_opencastvideo\opencast\api_client;
use mod_opencastvideo\opencast\config;

/**
 * Course with people, activities and a server that answers.
 *
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class testcase extends \advanced_testcase {
    /** @var fake_opencast */
    protected fake_opencast $server;
    /** @var \stdClass */
    protected \stdClass $course;
    /** @var \stdClass[] People by a short name */
    protected array $people = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->server = new fake_opencast();
        $this->connect();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['fullname' => 'A & B', 'shortname' => 'AB', 'enablecompletion' => 1]);
        foreach (['teacher' => 'editingteacher', 'tutor' => 'teacher', 'anna' => 'student', 'ben' => 'student'] as $name => $role) {
            $this->people[$name] = $generator->create_and_enrol($this->course, $role, ['firstname' => ucfirst($name)]);
        }
    }

    /**
     * Connects Moodle with the test server.
     *
     * @param array $settings More settings
     */
    protected function connect(array $settings = []): void {
        $settings += ['apiurl' => 'https://opencast.example.com', 'apiusername' => 'moodle', 'apipassword' => 'secret'];
        foreach ($settings as $name => $value) {
            set_config($name, $value, 'mod_opencastvideo');
        }
        $config = new config();
        \core\di::set(config::class, $config);
        \core\di::set(api_client::class, new fake_client($config, $this->server));
    }

    /**
     * Adds an activity. The user is an administrator for the moment, so every video can be used.
     *
     * @param array $data
     * @return activity
     */
    protected function activity(array $data = []): activity {
        global $USER;
        $user = $USER;
        $this->setAdminUser();
        $record = $this->getDataGenerator()->create_module('opencastvideo', $data + ['course' => $this->course->id]);
        $this->setUser($user);
        return activity::from_cmid((int) $record->cmid);
    }

    /**
     * Logs a person in.
     *
     * @param string $name
     * @return int Id
     */
    protected function login(string $name): int {
        $this->setUser($this->people[$name]);
        return (int) $this->people[$name]->id;
    }
}
