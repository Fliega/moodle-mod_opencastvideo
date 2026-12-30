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

namespace mod_opencastvideo\local;

/**
 * Times in a video as people read them.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clock {
    /**
     * Seconds as "4:05" or "1:04:05".
     *
     * @param int $seconds
     * @return string
     */
    public static function text(int $seconds): string {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds, 60) % 60;
        return $hours ? sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60) : sprintf('%d:%02d', $minutes, $seconds % 60);
    }

    /**
     * Length as "1 h 14 min" or "45 s", for lists.
     *
     * @param int $seconds
     * @return string
     */
    public static function length(int $seconds): string {
        if ($seconds < MINSECS) {
            return get_string('lengthseconds', 'mod_opencastvideo', $seconds);
        }
        $minutes = (int) round($seconds / 60);
        if ($minutes < 60) {
            return get_string('lengthminutes', 'mod_opencastvideo', $minutes);
        }
        return get_string('lengthhours', 'mod_opencastvideo', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]);
    }
}
