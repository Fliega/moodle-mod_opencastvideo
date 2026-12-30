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
 * One activity with its course module, context and settings.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity {
    /** One video. */
    public const MODE_SINGLE = 'single';
    /** All videos of a series. */
    public const MODE_SERIES = 'series';
    /** All videos of the course that a person can open. */
    public const MODE_HUB = 'hub';

    /** @var int Id of the activity */
    public readonly int $id;
    /** @var int */
    public readonly int $courseid;

    /**
     * Activity from its records.
     *
     * @param \stdClass $record
     * @param \cm_info $cm
     * @param \core\context\module $context
     */
    public function __construct(
        /** @var \stdClass */
        public readonly \stdClass $record,
        /** @var \cm_info */
        public readonly \cm_info $cm,
        /** @var \core\context\module */
        public readonly \core\context\module $context
    ) {
        $this->id = (int) $record->id;
        $this->courseid = (int) $record->course;
    }

    /**
     * Activity by the id of its course module.
     *
     * @param int $cmid
     * @return self
     */
    public static function from_cmid(int $cmid): self {
        global $DB;
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'opencastvideo');
        $record = $DB->get_record('opencastvideo', ['id' => $cm->instance], '*', MUST_EXIST);
        return new self($record, $cm, \core\context\module::instance($cm->id));
    }

    /**
     * Activity by its own id.
     *
     * @param int $id
     * @return self|null Null if the activity is being deleted
     */
    public static function from_id(int $id): ?self {
        $cm = get_coursemodule_from_instance('opencastvideo', $id);
        return $cm && !$cm->deletioninprogress ? self::from_cmid((int) $cm->id) : null;
    }

    /**
     * Activities of a course that a person can open now.
     *
     * @param \stdClass $course
     * @param int $userid
     * @return self[] By the id of the course module, in the order of the course page
     */
    public static function visible_in_course(\stdClass $course, int $userid): array {
        global $DB;
        $modules = [];
        foreach (get_fast_modinfo($course, $userid)->get_instances_of('opencastvideo') as $cm) {
            if ($cm->uservisible && !$cm->deletioninprogress) {
                $modules[(int) $cm->instance] = $cm;
            }
        }
        if (!$modules) {
            return [];
        }
        $records = $DB->get_records_list('opencastvideo', 'id', array_keys($modules));
        $list = [];
        foreach ($modules as $id => $cm) {
            $context = \core\context\module::instance($cm->id);
            if (isset($records[$id]) && has_capability('mod/opencastvideo:view', $context, $userid)) {
                $list[(int) $cm->id] = new self($records[$id], $cm, $context);
            }
        }
        return $list;
    }

    /**
     * Whether the activity shows the videos of other activities.
     *
     * @return bool
     */
    public function is_hub(): bool {
        return $this->record->displaymode === self::MODE_HUB;
    }

    /**
     * Whether a person may do something here.
     *
     * @param string $capability Without the name of the plugin
     * @param int|null $userid
     * @return bool
     */
    public function can(string $capability, ?int $userid = null): bool {
        return has_capability('mod/opencastvideo:' . $capability, $this->context, $userid);
    }

    /**
     * Stops a person who may not do something here.
     *
     * @param string $capability Without the name of the plugin
     * @param int|null $userid Null for the present person
     */
    public function require(string $capability, ?int $userid = null): void {
        require_capability('mod/opencastvideo:' . $capability, $this->context, $userid);
    }

    /**
     * Whether a person can open this activity now: active in the course, and not kept out by a restriction or by hiding.
     *
     * @param int $userid
     * @return bool
     */
    public function is_open_to(int $userid): bool {
        $user = \core_user::get_user($userid);
        return $user && !$user->deleted && !$user->suspended
            && can_access_course(get_course($this->courseid), $user, '', true)
            && $this->can('view', $userid)
            && \core_availability\info_module::is_user_visible($this->cm, $userid, false);
    }

    /**
     * Name for output that is escaped later.
     *
     * @return string
     */
    public function name(): string {
        return format_string($this->record->name, true, ['context' => $this->context, 'escape' => false]);
    }

    /**
     * Address of a page of the activity.
     *
     * @param string $page Without the ending
     * @param array $params
     * @return \core\url
     */
    public function url(string $page = 'view', array $params = []): \core\url {
        return new \core\url("/mod/opencastvideo/$page.php", ['id' => $this->cm->id] + $params);
    }

    /**
     * Deletes everything people have left here, for the course reset and the deletion of the activity.
     *
     * @param int $id Id of the activity
     */
    public static function delete_user_data(int $id): void {
        global $DB;
        $DB->delete_records_select(
            'opencastvideo_votes',
            'interactionid IN (SELECT i.id FROM {opencastvideo_interactions} i WHERE i.opencastvideoid = ?)',
            [$id]
        );
        // Polls and highlights that a teacher made are part of the teaching material.
        $DB->delete_records_select(
            'opencastvideo_interactions',
            'opencastvideoid = ? AND type <> ?',
            [$id, interactions::POLL]
        );
        $DB->delete_records('opencastvideo_notes', ['opencastvideoid' => $id]);
        $DB->delete_records('opencastvideo_analytics', ['opencastvideoid' => $id]);
        $cm = get_coursemodule_from_instance('opencastvideo', $id);
        if ($cm) {
            $context = \core\context\module::instance($cm->id, IGNORE_MISSING);
            if ($context) {
                get_file_storage()->delete_area_files($context->id, 'mod_opencastvideo', notes::FILEAREA);
            }
        }
    }
}
