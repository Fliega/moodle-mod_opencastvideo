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
 * Sends cards for learning as a file: for Anki, or as questions for the question bank.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\card_exporter;

require('../../config.php');

$id = required_param('id', PARAM_INT);
$text = required_param('a', PARAM_INT);
$format = required_param('format', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'opencastvideo');
require_login($course, false, $cm);
$activity = activity::from_cmid($id);
$activity->require('generateai');
$PAGE->set_url($activity->url('cards', ['a' => $text, 'format' => $format]));

$exporter = new card_exporter($activity, $text);
$name = clean_filename($activity->name() . ' - ' . get_string('cards', 'mod_opencastvideo'));
if ($format === 'xml') {
    send_file($exporter->xml(), $name . '.xml', 0, 0, true, true, 'application/xml');
} else {
    send_file($exporter->anki(), $name . '.txt', 0, 0, true, true, 'text/plain');
}
