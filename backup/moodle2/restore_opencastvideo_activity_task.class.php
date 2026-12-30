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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/opencastvideo/backup/moodle2/restore_opencastvideo_stepslib.php');

/**
 * Restore of an activity.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_opencastvideo_activity_task extends restore_activity_task {
    #[\Override]
    protected function define_my_settings() {
    }

    #[\Override]
    protected function define_my_steps() {
        $this->add_step(new restore_opencastvideo_activity_structure_step('opencastvideo_structure', 'opencastvideo.xml'));
    }

    /**
     * Texts that can hold links.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [new restore_decode_content('opencastvideo', ['intro'], 'opencastvideo')];
    }

    /**
     * How links find their activity again.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('OPENCASTVIDEOVIEWBYID', '/mod/opencastvideo/view.php?id=$1', 'course_module'),
            new restore_decode_rule('OPENCASTVIDEOEMBED', '/mod/opencastvideo/embed.php?id=$1', 'course_module'),
            new restore_decode_rule('OPENCASTVIDEOINDEX', '/mod/opencastvideo/index.php?id=$1', 'course'),
        ];
    }

    /**
     * Rules for old logs. There are none.
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules() {
        return [];
    }
}
