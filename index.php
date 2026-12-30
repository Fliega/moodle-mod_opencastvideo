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
 * All videos of a course.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_course_login($course, true);
$context = \core\context\course::instance($course->id);

$PAGE->set_url('/mod/opencastvideo/index.php', ['id' => $course->id]);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($course->shortname . ': ' . get_string('hub', 'mod_opencastvideo'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('hub', 'mod_opencastvideo'));
$PAGE->add_body_class('ocv-hubpage');

$event = \mod_opencastvideo\event\course_module_instance_list_viewed::create(['context' => $context]);
$event->add_record_snapshot('course', $course);
$event->trigger();

$output = $PAGE->get_renderer('mod_opencastvideo');
echo $output->header();
echo $output->heading(get_string('hub', 'mod_opencastvideo'));
echo $output->render(new \mod_opencastvideo\output\hub($course, (int) $USER->id));
echo $output->footer();
