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

use mod_opencastvideo\local\activity;

/**
 * Creates activities for tests.
 *
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_opencastvideo_generator extends testing_module_generator {
    #[\Override]
    public function create_instance($record = null, ?array $options = null) {
        $record = (object) (array) $record;
        $defaults = [
            'displaymode' => activity::MODE_SINGLE,
            'oceventid' => 'video-sorting',
            'ocseriesid' => 'series-algorithms',
            'grade' => 0,
            'completionwatchpct' => 0,
            'enablepodcast' => 1,
            'enablesilenceskip' => 1,
            'enableqa' => 1,
            'enablemoments' => 1,
            'retentiondays' => -1,
        ];
        foreach ($defaults as $name => $value) {
            $record->$name ??= $value;
        }
        if ($record->oceventid === '-') {
            // Tables of the browser tests cannot tell an empty value from a missing one.
            $record->oceventid = '';
        }
        return parent::create_instance($record, (array) $options);
    }
}
