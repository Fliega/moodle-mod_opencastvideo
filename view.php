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
 * Page of the activity: the player, or all videos of the course.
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
$time = optional_param('t', -1, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'opencastvideo');
require_course_login($course, true, $cm);
$activity = activity::from_cmid($id);
$activity->require('view');

$url = $activity->url('view', $eventid !== '' ? ['e' => $eventid] : []);
$PAGE->set_url($url);
$PAGE->set_title($course->shortname . ': ' . $activity->name());
$PAGE->set_heading($course->fullname);
$PAGE->set_activity_record($activity->record);
$PAGE->add_body_class($activity->is_hub() ? 'ocv-hubpage' : 'ocv-watchpage');

$viewed = \mod_opencastvideo\event\course_module_viewed::create(['objectid' => $activity->id, 'context' => $activity->context]);
$viewed->add_record_snapshot('course', $course);
$viewed->add_record_snapshot('opencastvideo', $activity->record);
$viewed->trigger();
require_once($CFG->libdir . '/completionlib.php');
(new completion_info($course))->set_module_viewed($cm);

$output = $PAGE->get_renderer('mod_opencastvideo');
if ($activity->is_hub()) {
    echo $output->header();
    echo $output->render(new \mod_opencastvideo\output\hub($course, (int) $USER->id));
    echo $output->footer();
    exit;
}

if ($activity->record->displaymode === activity::MODE_SERIES && $activity->record->ocseriesid) {
    library::freshen_series($activity->record->ocseriesid);
}
$event = library::event_of($activity, $eventid);
if (!$event && $eventid !== '') {
    // An old link to a video that is gone still leads to the activity.
    $event = library::event_of($activity, '');
}

echo $output->header();
echo $output->render(new \mod_opencastvideo\output\watch($activity, $event, (int) $USER->id, $time));
echo $output->footer();
