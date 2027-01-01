<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * A small web server on this computer for the tests of the connection to Opencast. The first part of the path says how it behaves.
 *
 * It is started by the test, prints its port, and ends when the test closes its input.
 *
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing, moodle.Files.MoodleInternal.MoodleInternalGlobalState
if (PHP_SAPI !== 'cli') {
    exit;
}
$certificate = $argv[1] ?? '';
$context = stream_context_create($certificate ? ['ssl' => ['local_cert' => $certificate]] : []);
$server = stream_socket_server(
    ($certificate ? 'tls' : 'tcp') . '://127.0.0.1:0',
    $errno,
    $error,
    STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
    $context
);
$name = stream_socket_get_name($server, false);
echo substr($name, strrpos($name, ':') + 1) . "\n";
$silent = [];
while (true) {
    $read = [$server, STDIN];
    $write = $except = null;
    if (!stream_select($read, $write, $except, 60) || in_array(STDIN, $read, true)) {
        exit;
    }
    $client = @stream_socket_accept($server, 5);
    if (!$client) {
        // For example a refused certificate.
        continue;
    }
    $head = '';
    while (($line = fgets($client)) !== false && trim($line) !== '') {
        $head .= $line;
    }
    $length = preg_match('/^Content-Length: (\d+)/mi', $head, $found) ? (int) $found[1] : 0;
    $body = $length ? stream_get_contents($client, $length) : '';
    $path = explode(' ', $head)[1] ?? '/';
    $echo = json_encode(['head' => $head, 'body' => $body]);
    $answer = match (explode('/', strtok($path, '?'))[1]) {
        'login' => "HTTP/1.1 401 Unauthorized\r\nContent-Length: 15\r\n\r\n<p>/opt/oc</p>\n",
        'cut' => "HTTP/1.1 200 OK\r\nContent-Length: 5000\r\n\r\n{\"identifier\": ",
        'page' => "HTTP/1.1 200 OK\r\nContent-Length: 16\r\n\r\n<html>Off</html>",
        'elsewhere' => "HTTP/1.1 302 Found\r\nLocation: http://localhost:" . substr($name, strrpos($name, ':') + 1)
            . "/echo\r\nContent-Length: 0\r\n\r\n",
        'large' => "HTTP/1.1 200 OK\r\nContent-Length: 8000000\r\n\r\n" . str_repeat('a', 8000000),
        'silent' => '',
        default => "HTTP/1.1 200 OK\r\nContent-Length: " . strlen($echo) . "\r\n\r\n" . $echo,
    };
    if ($answer === '') {
        $silent[] = $client;
        continue;
    }
    @fwrite($client, $answer);
    fclose($client);
}
