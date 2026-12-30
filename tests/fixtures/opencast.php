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
 * Opencast server for the browser tests. It answers on test sites only.
 *
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// The login of the service account is not needed for test data.
// phpcs:ignore moodle.Files.RequireLogin.Missing
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../../../config.php');

if (!defined('BEHAT_SITE_RUNNING')) {
    http_response_code(404);
    exit;
}
require_once(__DIR__ . '/../classes/fake_opencast.php');

$path = (string) ($_SERVER['PATH_INFO'] ?? '');
if (str_starts_with($path, '/static/')) {
    $file = \mod_opencastvideo\tests\fake_opencast::file($path);
    if (!$file) {
        http_response_code(404);
        exit;
    }
    require_once($CFG->libdir . '/filelib.php');
    send_file($file, basename($file), 60, 0, false, false, '', false, ['dontforcesvgdownload' => true]);
}

$server = new \mod_opencastvideo\tests\fake_opencast($CFG->wwwroot . '/mod/opencastvideo/tests/fixtures/opencast.php/static');
// An uploaded video is known to later requests too, and it is ready when it is asked for.
if (get_config('mod_opencastvideo', 'fakeuploaded')) {
    $server->events['video-uploaded'] = $server->event(
        'video-uploaded',
        'Uploaded lecture',
        \mod_opencastvideo\tests\fake_opencast::SERIES,
        '2026-10-26T08:00:00Z'
    );
}
if (str_starts_with($path, '/ingest/') && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'json')) {
    // The real server does the same.
    http_response_code(406);
    exit;
}
if (str_starts_with($path, '/ingest/ingest/')) {
    set_config('fakeuploaded', 1, 'mod_opencastvideo');
}
[$status, $body] = $server->respond($_SERVER['REQUEST_METHOD'], $path, $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET);
http_response_code($status);
header('Content-Type: application/json');
echo $body;
