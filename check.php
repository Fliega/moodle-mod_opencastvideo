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
 * Page for administrators that tries the connection to Opencast.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\connection_check;

require('../../config.php');

require_login(null, false);
$context = \core\context\system::instance();
require_capability('moodle/site:config', $context);

$url = new \core\url('/mod/opencastvideo/check.php');
$settings = new \core\url('/admin/settings.php', ['section' => 'modsettingopencastvideo']);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('check', 'mod_opencastvideo'));
$PAGE->set_heading(get_string('modulename', 'mod_opencastvideo'));
$PAGE->navbar->add(get_string('modulename', 'mod_opencastvideo'), $settings);
$PAGE->navbar->add(get_string('check', 'mod_opencastvideo'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('check', 'mod_opencastvideo'));
echo $OUTPUT->render_from_template('mod_opencastvideo/check', [
    'results' => \core\di::get(connection_check::class)->run(),
    'url' => $url->out(false),
    'settingsurl' => $settings->out(false),
]);
echo $OUTPUT->footer();
