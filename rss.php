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
 * Podcast of a course for one person, and the way to its sound files.
 *
 * Podcast apps cannot log in, so the address holds a long secret. The rights of the person are checked at every request.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\library;
use mod_opencastvideo\local\manifest;
use mod_opencastvideo\local\podcast;
use mod_opencastvideo\local\tokens;
use mod_opencastvideo\opencast\url_signer;

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing
require('../../config.php');

$token = required_param('token', PARAM_ALPHANUM);
$eventid = optional_param('e', '', PARAM_RAW_TRIMMED);

header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$found = tokens::open_podcast($token);
if (!$found) {
    http_response_code(404);
    die();
}
// Groups, dates and other restrictions are those of the person the address belongs to.
\core\session\manager::set_user($found['user']);
$PAGE->set_context(\core\context\course::instance($found['course']->id));
$PAGE->set_url('/mod/opencastvideo/rss.php');
$podcast = new podcast($found['course'], (int) $found['user']->id, $token);

if ($eventid === '') {
    tokens::count_use($found['row']);
    header('Content-Type: application/rss+xml; charset=utf-8');
    header('Cache-Control: private, max-age=300');
    echo $podcast->xml();
    die();
}

$episode = isset($podcast->items()[$eventid]) ? library::episode($eventid) : null;
$audio = $episode ? manifest::audio($episode) : null;
if (!$audio) {
    http_response_code(404);
    die();
}
header('Cache-Control: no-store');
header('Location: ' . \core\di::get(url_signer::class)->sign($audio['url']), true, 302);
