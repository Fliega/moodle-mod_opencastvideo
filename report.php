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
 * Figures about a video for teachers.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\analytics;
use mod_opencastvideo\local\clock;
use mod_opencastvideo\local\library;

require('../../config.php');

$id = required_param('id', PARAM_INT);
$eventid = optional_param('e', '', PARAM_RAW_TRIMMED);
$order = optional_param('order', 'name', PARAM_TEXT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$download = optional_param('download', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'opencastvideo');
require_login($course, false, $cm);
$activity = activity::from_cmid($id);
$activity->require('viewanalytics');

$event = $activity->is_hub() ? null : library::event_of($activity, $eventid);
$url = $activity->url('report', $event ? ['e' => $event->oceventid] : []);
$PAGE->set_url($url);
$PAGE->set_title($activity->name() . ': ' . get_string('report', 'mod_opencastvideo'));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->set_attrs(['hidecompletion' => true, 'description' => '']);
$PAGE->add_body_class('ocv-reportpage');
$groupid = (int) groups_get_activity_group($cm, true);

$viewed = \mod_opencastvideo\event\report_viewed::create(['context' => $activity->context, 'objectid' => $activity->id]);
$viewed->trigger();

if ($download && $event) {
    require_sesskey();
    $rows = (new analytics($activity, (int) $USER->id, $groupid))->rows($event->oceventid);
    $columns = [
        get_string('fullnameuser'),
        get_string('report_percent', 'mod_opencastvideo'),
        get_string('report_position', 'mod_opencastvideo'),
        get_string('report_time', 'mod_opencastvideo'),
    ];
    $full = has_capability('moodle/site:viewfullnames', $activity->context);
    $name = clean_filename($activity->name() . ' - ' . $event->title);
    $format = static function (\stdClass $user) use ($full): array {
        $fullname = fullname($user, $full);
        return [
            // A name that starts like a formula would run in a spreadsheet.
            preg_match('/^[=+\-@\t\r]/', $fullname) ? "'" . $fullname : $fullname,
            (int) $user->percentwatched,
            $user->percentwatched !== null ? clock::text((int) $user->lastposition) : '',
            $user->lastwatched ? userdate((int) $user->lastwatched, get_string('strftimedatetimeshort', 'core_langconfig')) : '',
        ];
    };
    \core\dataformat::download_data($name, 'csv', $columns, array_values($rows), $format);
    exit;
}

$output = $PAGE->get_renderer('mod_opencastvideo');
echo $output->header();
echo groups_print_activity_menu($cm, $url, true);
echo $output->render(new \mod_opencastvideo\output\report($activity, $event, (int) $USER->id, $groupid, $order, $page));
echo $output->footer();
