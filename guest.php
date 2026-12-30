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
 * One video for a guest who has a link. There is no login, the secret in the address takes its place.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\library;
use mod_opencastvideo\local\previews;
use mod_opencastvideo\local\tokens;
use mod_opencastvideo\output\player_data;

// phpcs:ignore moodle.Files.RequireLogin.Missing
require('../../config.php');

$token = required_param('token', PARAM_ALPHANUM);

$PAGE->set_context(\core\context\system::instance());
$PAGE->set_url('/mod/opencastvideo/guest.php', ['token' => $token]);
$PAGE->set_pagelayout('embedded');
$PAGE->add_body_class('ocv-guestpage');
// The address is the key. It must not reach other sites or search engines.
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

$guest = tokens::open_guest($token);
if (!$guest) {
    http_response_code(404);
    $PAGE->set_title(get_string('guest_ended', 'mod_opencastvideo'));
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('mod_opencastvideo/guest', ['ended' => true]);
    echo $OUTPUT->footer();
    exit;
}
$event = $guest['event'];
$link = ['token' => $token];
$data = (new player_data($guest['activity'], $event))->video($link);
tokens::count_use($guest['row']);
\mod_opencastvideo\event\guest_link_used::log($guest['activity'], $guest['row']);

$ready = $data['status'] === library::READY;
$image = new \core\url('/mod/opencastvideo/preview.php', $link + ['e' => $event->oceventid]);
$PAGE->set_title($event->title);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_opencastvideo/guest', [
    'video' => [
        'title' => $event->title,
        'presenter' => (string) $event->presenter,
        'image' => $event->preview ? $image->out(false) : '',
        'ready' => $ready,
    ],
    'until' => get_string('guest_until', 'mod_opencastvideo', userdate((int) $guest['row']->timeexpires)),
    'config' => json_encode(['offline' => true, 'time' => -1, 'watchurl' => ''], JSON_THROW_ON_ERROR),
    'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
]);
echo $OUTPUT->footer();
