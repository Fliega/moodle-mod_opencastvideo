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
 * Captions of a video for the player.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\gate;
use mod_opencastvideo\local\manifest;
use mod_opencastvideo\opencast\vtt;

// The login is checked in the class. A guest has a secret link instead.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require('../../config.php');

[$activity, $event] = gate::open(
    optional_param('id', 0, PARAM_INT),
    optional_param('e', '', PARAM_RAW_TRIMMED),
    optional_param('token', '', PARAM_ALPHANUM)
);
$cues = manifest::cues($activity, $event, optional_param('lang', '', PARAM_ALPHANUMEXT));
if (!$cues) {
    gate::refuse();
}
send_file(vtt::build($cues), 'captions.vtt', 300, 0, true, false, 'text/vtt', false, ['cacheability' => 'private']);
