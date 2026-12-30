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
 * Page where teachers upload and prepare a video.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\library;

require('../../config.php');

$id = required_param('id', PARAM_INT);
$eventid = optional_param('e', '', PARAM_RAW_TRIMMED);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'opencastvideo');
require_login($course, false, $cm);
$activity = activity::from_cmid($id);
$activity->require('manage');

$PAGE->set_url($activity->url('studio', $eventid !== '' ? ['e' => $eventid] : []));
$PAGE->set_title($activity->name() . ': ' . get_string('studio', 'mod_opencastvideo'));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->set_attrs(['hidecompletion' => true, 'description' => '']);
$PAGE->add_body_class('ocv-studiopage');

$event = $activity->is_hub() ? null : library::event_of($activity, $eventid);
$output = $PAGE->get_renderer('mod_opencastvideo');
echo $output->header();
echo $output->render(new \mod_opencastvideo\output\studio($activity, $event, (int) $USER->id));
echo $output->footer();
