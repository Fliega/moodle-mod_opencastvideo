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

declare(strict_types=1);

namespace mod_opencastvideo\opencast;

/**
 * Opencast could not be reached, or it refused a request.
 *
 * People see a general sentence. The details are for administrators and stay in the debug information.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_exception extends \moodle_exception {
    /**
     * Error with the HTTP status.
     *
     * @param int $status 0 if there was no answer
     * @param string $details For administrators
     */
    public function __construct(
        /** @var int HTTP status */
        public readonly int $status,
        string $details = ''
    ) {
        $key = match (true) {
            $status === 404 => 'error_videomissing',
            $status >= 400 && $status < 500 && $status !== 429 => 'error_opencastrefused',
            default => 'error_opencastdown',
        };
        parent::__construct($key, 'mod_opencastvideo', '', null, $details);
    }

    /**
     * Whether another try later can help.
     *
     * @return bool
     */
    public function is_temporary(): bool {
        return $this->status === 0 || $this->status === 429 || $this->status >= 500;
    }
}
