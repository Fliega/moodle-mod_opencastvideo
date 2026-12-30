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

namespace mod_opencastvideo\tests;

use mod_opencastvideo\opencast\api_client;
use mod_opencastvideo\opencast\api_exception;
use mod_opencastvideo\opencast\config;

/**
 * Client that asks the class with test data and never the network.
 *
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_client extends api_client {
    /**
     * Client for a server.
     *
     * @param config $config
     * @param fake_opencast $server
     */
    public function __construct(
        config $config,
        /** @var fake_opencast */
        private readonly fake_opencast $server
    ) {
        parent::__construct($config);
    }

    #[\Override]
    protected function request(string $method, string $path, array $params = [], int $timeout = 0): string {
        [$status, $body] = $this->server->respond($method, $path, $params);
        if ($status > 299) {
            throw new api_exception($status, "$method $path: $status");
        }
        return $body;
    }

    #[\Override]
    public function download(string $url, int $limit = 5242880): string {
        $this->server->requests[] = 'FILE ' . basename(strtok($url, '?'));
        $file = fake_opencast::file(strtok($url, '?'));
        if ($this->server->status || !$file) {
            throw new api_exception($this->server->status ?: 404, $url);
        }
        return file_get_contents($file);
    }
}
