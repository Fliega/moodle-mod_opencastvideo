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
 * Secret links for guests and for podcast apps.
 *
 * Only a hash is stored. Somebody who can read the database cannot open the links.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tokens {
    /** Link for somebody without an account, to one video. */
    public const GUEST = 'guest';
    /** Podcast of a course, for one person. */
    public const PODCAST = 'podcast';
    /** Most open guest links of one activity. */
    private const MAX_GUEST = 50;

    /**
     * Creates a link.
     *
     * @param string $type
     * @param array $fields
     * @return array Secret and row
     */
    private static function create(string $type, array $fields): array {
        global $DB;
        $secret = bin2hex(random_bytes(32));
        $id = $DB->insert_record('opencastvideo_tokens', $fields + [
            'type' => $type,
            'tokenhash' => self::hash($secret),
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
        return [$secret, $DB->get_record('opencastvideo_tokens', ['id' => $id], '*', MUST_EXIST)];
    }

    /**
     * Hash of a secret. The secret is long and random, so it needs no salt.
     *
     * @param string $secret
     * @return string
     */
    private static function hash(string $secret): string {
        return hash('sha256', $secret);
    }

    /**
     * Row of a secret that has not ended.
     *
     * @param string $type
     * @param string $secret
     * @return \stdClass|null
     */
    private static function find(string $type, string $secret): ?\stdClass {
        global $DB;
        if (!preg_match('/^[0-9a-f]{64}$/', $secret)) {
            return null;
        }
        $row = $DB->get_record('opencastvideo_tokens', ['tokenhash' => self::hash($secret), 'type' => $type]);
        $now = \core\di::get(\core\clock::class)->time();
        return $row && (!$row->timeexpires || $row->timeexpires > $now) ? $row : null;
    }

    /**
     * Counts that a link was used.
     *
     * @param \stdClass $row
     */
    public static function count_use(\stdClass $row): void {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $DB->execute('UPDATE {opencastvideo_tokens} SET uses = uses + 1, timelastused = ? WHERE id = ?', [$now, $row->id]);
    }

    /**
     * Whether guest links are allowed on this site.
     *
     * @return bool
     */
    public static function guests_allowed(): bool {
        return (bool) get_config('mod_opencastvideo', 'guestlinks');
    }

    /**
     * Longest time a guest link is open, in days.
     *
     * @return int
     */
    public static function max_days(): int {
        return max(1, (int) (get_config('mod_opencastvideo', 'guestmaxdays') ?: 90));
    }

    /**
     * Creates a link for a guest.
     *
     * @param activity $activity
     * @param \stdClass $event
     * @param int $userid
     * @param string $label Who it is for
     * @param int $days
     * @return \core\url
     */
    public static function create_guest(activity $activity, \stdClass $event, int $userid, string $label, int $days): \core\url {
        global $DB;
        $activity->require('createguestlink', $userid);
        if (!self::guests_allowed()) {
            throw new \moodle_exception('error_off', 'mod_opencastvideo');
        }
        if (count(self::guests($activity)) >= self::MAX_GUEST) {
            throw new \moodle_exception('error_toomany', 'mod_opencastvideo');
        }
        $label = notes::clean($label, 255);
        if ($label === '') {
            throw new \moodle_exception('error_emptytext', 'mod_opencastvideo');
        }
        $days = max(1, min(self::max_days(), $days));
        [$secret, $row] = self::create(self::GUEST, [
            'opencastvideoid' => $activity->id,
            'course' => $activity->courseid,
            'userid' => $userid,
            'oceventid' => $event->oceventid,
            'label' => $label,
            'timeexpires' => \core\di::get(\core\clock::class)->time() + $days * DAYSECS,
        ]);
        \mod_opencastvideo\event\guest_link_created::log($activity, $row);
        return new \core\url('/mod/opencastvideo/guest.php', ['token' => $secret]);
    }

    /**
     * Guest links of an activity that are still open.
     *
     * @param activity $activity
     * @return \stdClass[]
     */
    public static function guests(activity $activity): array {
        global $DB;
        return $DB->get_records_select(
            'opencastvideo_tokens',
            'opencastvideoid = ? AND type = ? AND timeexpires > ?',
            [$activity->id, self::GUEST, \core\di::get(\core\clock::class)->time()],
            'timecreated DESC, id DESC'
        );
    }

    /**
     * Ends a guest link.
     *
     * @param activity $activity
     * @param int $id
     * @param int $userid
     */
    public static function revoke_guest(activity $activity, int $id, int $userid): void {
        global $DB;
        $activity->require('createguestlink', $userid);
        $where = ['id' => $id, 'opencastvideoid' => $activity->id, 'type' => self::GUEST];
        $row = $DB->get_record('opencastvideo_tokens', $where, '*', MUST_EXIST);
        $DB->delete_records('opencastvideo_tokens', ['id' => $row->id]);
        \mod_opencastvideo\event\guest_link_revoked::log($activity, $row);
    }

    /**
     * Activity and video of a guest link.
     *
     * The link ends with everything it stands on: the right of the person who made it, and the activity being open.
     *
     * @param string $secret
     * @return array|null With row, activity and event
     */
    public static function open_guest(string $secret): ?array {
        $row = self::guests_allowed() ? self::find(self::GUEST, $secret) : null;
        $activity = $row ? activity::from_id((int) $row->opencastvideoid) : null;
        if (!$activity) {
            return null;
        }
        $maker = \core_user::get_user((int) $row->userid);
        $course = get_course($activity->courseid);
        if (
            !$maker || $maker->deleted || $maker->suspended
            || !$course->visible || !$activity->cm->visible
            || !$activity->can('createguestlink', (int) $maker->id)
            || !can_access_course($course, $maker, '', true)
        ) {
            return null;
        }
        $event = library::event_of($activity, (string) $row->oceventid);
        return $event ? ['row' => $row, 'activity' => $activity, 'event' => $event] : null;
    }

    /**
     * Whether podcasts are allowed on this site.
     *
     * @return bool
     */
    public static function podcasts_allowed(): bool {
        return (bool) get_config('mod_opencastvideo', 'podcasts');
    }

    /**
     * Creates the podcast address of a person for a course. The one before stops working.
     *
     * @param int $courseid
     * @param int $userid
     * @return \core\url
     */
    public static function create_podcast(int $courseid, int $userid): \core\url {
        if (!self::podcasts_allowed()) {
            throw new \moodle_exception('error_off', 'mod_opencastvideo');
        }
        self::delete_podcast($courseid, $userid);
        [$secret] = self::create(self::PODCAST, ['course' => $courseid, 'userid' => $userid]);
        return new \core\url('/mod/opencastvideo/rss.php', ['token' => $secret]);
    }

    /**
     * Ends the podcast address of a person.
     *
     * @param int $courseid
     * @param int $userid
     */
    public static function delete_podcast(int $courseid, int $userid): void {
        global $DB;
        $DB->delete_records('opencastvideo_tokens', ['type' => self::PODCAST, 'course' => $courseid, 'userid' => $userid]);
    }

    /**
     * Whether a person has a podcast address for a course.
     *
     * @param int $courseid
     * @param int $userid
     * @return bool
     */
    public static function has_podcast(int $courseid, int $userid): bool {
        global $DB;
        return $DB->record_exists('opencastvideo_tokens', ['type' => self::PODCAST, 'course' => $courseid, 'userid' => $userid]);
    }

    /**
     * Person and course of a podcast address. The access to the course is checked at every request.
     *
     * @param string $secret
     * @return array|null With row, user and course
     */
    public static function open_podcast(string $secret): ?array {
        global $DB;
        $row = self::podcasts_allowed() ? self::find(self::PODCAST, $secret) : null;
        if (!$row) {
            return null;
        }
        $user = \core_user::get_user((int) $row->userid);
        $course = $DB->get_record('course', ['id' => $row->course]);
        if (!$user || $user->deleted || $user->suspended || !$course || !can_access_course($course, $user, '', true)) {
            return null;
        }
        return ['row' => $row, 'user' => $user, 'course' => $course];
    }
}
