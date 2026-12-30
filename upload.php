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
 * Takes one piece of an upload. The browser sends large recordings in pieces, so a lost connection costs little.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\uploads;

define('AJAX_SCRIPT', true);

require('../../config.php');

$id = required_param('id', PARAM_INT);
$clip = required_param('clip', PARAM_INT);
$offset = required_param('offset', PARAM_INT);

require_login(null, false, null, false, true);
require_sesskey();
$PAGE->set_context(\core\context\system::instance());
$PAGE->set_url('/mod/opencastvideo/upload.php');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    throw new \moodle_exception('invalidaccess');
}
$upload = uploads::own($id, (int) $USER->id);
require_capability('mod/opencastvideo:upload', \core\context\course::instance($upload->course));
\core\session\manager::write_close();
\core_php_time_limit::raise(300);

$body = fopen('php://input', 'rb');
$size = uploads::write($upload, $clip, $offset, $body);
fclose($body);
header('Content-Type: application/json');
echo json_encode(['size' => $size]);
