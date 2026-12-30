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
 * Sends the own notes as a file.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\note_exporter;

require('../../config.php');

$id = required_param('id', PARAM_INT);
$eventid = optional_param('e', '', PARAM_RAW_TRIMMED);
$format = required_param('format', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'opencastvideo');
require_course_login($course, true, $cm);
$activity = activity::from_cmid($id);
$activity->require('view');
$PAGE->set_url($activity->url('notes', ['format' => $format]));
\core\session\manager::write_close();

$exporter = new note_exporter($activity, (int) $USER->id, $eventid);
if ($format === 'pdf') {
    $exporter->send_pdf();
} else {
    $exporter->send_markdown();
}
