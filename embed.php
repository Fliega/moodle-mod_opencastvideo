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
 * Player without the page around it, for a page, a book or a forum. The login and all restrictions are checked as usual.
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
$event = $activity->is_hub() ? null : library::event_of($activity, $eventid);

$PAGE->set_url($activity->url('embed', $eventid !== '' ? ['e' => $eventid] : []));
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($activity->name());
$PAGE->add_body_class('ocv-embedpage');
// Only the video: the page around it has its own heading and navigation.
$PAGE->activityheader->disable();
if (method_exists($PAGE, 'set_show_navigation_footer')) {
    // Moodle 5.3 and later.
    $PAGE->set_show_navigation_footer(false);
}

$output = $PAGE->get_renderer('mod_opencastvideo');
$data = (new \mod_opencastvideo\output\watch($activity, $event, (int) $USER->id, $time))->export_for_template($output);
echo $output->header();
echo $output->render_from_template('mod_opencastvideo/embed', $data + ['openurl' => $activity->url()->out(false)]);
echo $output->footer();
