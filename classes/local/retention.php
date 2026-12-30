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

use mod_opencastvideo\opencast\api_client;
use mod_opencastvideo\opencast\api_exception;

/**
 * Takes recordings away some time after the end of a course.
 *
 * Nothing happens without a message to the teachers a week before.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class retention {
    /** The activity follows the setting of the site. */
    public const SITE_DEFAULT = -1;
    /** Days between the message and the action. */
    public const NOTICE_DAYS = 7;
    /** Only hides the activity in Moodle. */
    public const ACTION_HIDE = 'hide';
    /** Hides the activity and takes the video back in Opencast too. */
    public const ACTION_RETRACT = 'retract';

    /**
     * Days a recording stays after the end of the course.
     *
     * @param \stdClass $record Row of the activity
     * @return int 0 for ever
     */
    public static function days(\stdClass $record): int {
        $days = (int) $record->retentiondays;
        return $days === self::SITE_DEFAULT ? max(0, (int) get_config('mod_opencastvideo', 'retentiondays')) : max(0, $days);
    }

    /**
     * When the recording is taken away.
     *
     * @param \stdClass $record
     * @param int $courseend
     * @return int Unix time, 0 for never
     */
    public static function due(\stdClass $record, int $courseend): int {
        $days = self::days($record);
        return $days && $courseend ? $courseend + $days * DAYSECS : 0;
    }

    /**
     * Looks at all activities. Called once a day.
     */
    public static function run(): void {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $rows = $DB->get_recordset_sql(
            'SELECT o.*, c.enddate
               FROM {opencastvideo} o
               JOIN {course} c ON c.id = o.course
              WHERE c.enddate > 0 AND o.retentiondays <> 0 AND o.displaymode <> ?',
            [activity::MODE_HUB]
        );
        foreach ($rows as $record) {
            try {
                self::check($record, self::due($record, (int) $record->enddate), $now);
            } catch (\Throwable $e) {
                // One broken activity must not stop the others.
                mtrace("Activity $record->id: " . $e->getMessage());
            }
        }
        $rows->close();
    }

    /**
     * Sends the message or acts, if it is time.
     *
     * @param \stdClass $record
     * @param int $due
     * @param int $now
     */
    private static function check(\stdClass $record, int $due, int $now): void {
        global $DB;
        if (!$due || $due - self::NOTICE_DAYS * DAYSECS > $now) {
            if ($record->retentionstate || $record->retentionnotified) {
                // The course goes on for longer, so everything starts again.
                $DB->update_record('opencastvideo', ['id' => $record->id, 'retentionstate' => 0, 'retentionnotified' => 0]);
            }
            return;
        }
        $activity = $record->retentionstate ? null : activity::from_id((int) $record->id);
        if (!$activity) {
            return;
        }
        if (!$record->retentionnotified) {
            self::announce($activity, max($due, $now + self::NOTICE_DAYS * DAYSECS));
            $DB->set_field('opencastvideo', 'retentionnotified', $now, ['id' => $record->id]);
            return;
        }
        if ($due <= $now && $record->retentionnotified <= $now - self::NOTICE_DAYS * DAYSECS) {
            self::act($activity);
        }
    }

    /**
     * Tells the teachers what will happen.
     *
     * @param activity $activity
     * @param int $time
     */
    private static function announce(activity $activity, int $time): void {
        // Also for a hidden activity: its recordings are taken back in Opencast all the same.
        $url = new \core\url('/course/modedit.php', ['update' => $activity->cm->id]);
        $users = get_users_by_capability($activity->context, 'mod/opencastvideo:manage', 'u.id, u.timezone', 'u.id', 0, 200);
        $users = array_filter($users, static fn(\stdClass $user): bool => $activity->is_open_to((int) $user->id));
        // Nobody in the course may be left. The administrator hears about it then.
        foreach (array_slice($users, 0, 20) ?: [get_admin()] as $user) {
            notifier::message(
                'retention',
                $activity,
                (int) $user->id,
                0,
                ['date' => userdate($time, '', $user->timezone ?? 99)],
                $url
            );
        }
    }

    /**
     * Takes the recording away.
     *
     * @param activity $activity
     */
    private static function act(activity $activity): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        if (get_config('mod_opencastvideo', 'retentionaction') === self::ACTION_RETRACT) {
            self::retract($activity);
        }
        set_coursemodule_visible($activity->cm->id, 0);
        $DB->set_field('opencastvideo', 'retentionstate', 1, ['id' => $activity->id]);
        $DB->delete_records('opencastvideo_tokens', ['opencastvideoid' => $activity->id, 'type' => tokens::GUEST]);
        \mod_opencastvideo\event\recording_retired::log($activity, $activity->record);
    }

    /**
     * Takes the videos back in Opencast, unless another activity still shows them.
     *
     * @param activity $activity
     */
    private static function retract(activity $activity): void {
        $workflow = trim((string) get_config('mod_opencastvideo', 'retractworkflow')) ?: 'retract';
        foreach (library::events($activity) as $event) {
            if ($event->status !== library::READY || self::used_elsewhere($activity, $event)) {
                continue;
            }
            try {
                \core\di::get(api_client::class)->start_workflow($event->oceventid, $workflow);
            } catch (api_exception $e) {
                if ($e->is_temporary()) {
                    throw $e;
                }
                mtrace("Video $event->oceventid: " . $e->getMessage() . ' ' . $e->debuginfo);
            }
        }
    }

    /**
     * Whether another activity shows the video and has not reached its end.
     *
     * @param activity $activity
     * @param \stdClass $event
     * @return bool
     */
    private static function used_elsewhere(activity $activity, \stdClass $event): bool {
        global $DB;
        return $DB->record_exists_select(
            'opencastvideo',
            'id <> :id AND retentionstate = 0 AND (oceventid = :eventid OR ocseriesid = :seriesid)',
            ['id' => $activity->id, 'eventid' => $event->oceventid, 'seriesid' => (string) $event->ocseriesid]
        );
    }
}
