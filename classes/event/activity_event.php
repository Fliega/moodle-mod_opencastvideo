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

namespace mod_opencastvideo\event;

use mod_opencastvideo\local\activity;

/**
 * Base of the events of the activity.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class activity_event extends \core\event\base {
    /** Table of the object. */
    protected const TABLE = 'opencastvideo_interactions';
    /** Kind of change: c, r, u or d. */
    protected const CRUD = 'c';
    /** Educational level. */
    protected const LEVEL = self::LEVEL_PARTICIPATING;

    #[\Override]
    protected function init() {
        $this->data['objecttable'] = static::TABLE;
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = static::LEVEL;
    }

    /**
     * Logs an event.
     *
     * @param activity $activity
     * @param \stdClass $row Object of the event
     */
    public static function log(activity $activity, \stdClass $row): void {
        static::create(['context' => $activity->context, 'objectid' => (int) $row->id])->trigger();
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_' . substr(strrchr(static::class, '\\'), 1), 'mod_opencastvideo');
    }

    #[\Override]
    public function get_description() {
        $name = substr(strrchr(static::class, '\\'), 1);
        return "$name: user '$this->userid', object '$this->objectid', course module '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        return new \core\url('/mod/opencastvideo/view.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return \core\event\base::NOT_MAPPED;
    }
}
