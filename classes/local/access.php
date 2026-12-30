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
 * Which series and videos a teacher may use.
 *
 * The service account sees every recording of the institution. Without this class, a teacher could enter the id of any
 * video and show it in the own course.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * Rules for one person in one course.
     *
     * @param int $courseid
     * @param int $userid
     */
    public function __construct(
        /** @var int */
        private readonly int $courseid,
        /** @var int */
        private readonly int $userid
    ) {
    }

    /**
     * Whether the person may use everything in Opencast.
     *
     * @return bool
     */
    public function is_unlimited(): bool {
        $context = \core\context\course::instance($this->courseid);
        return has_capability('mod/opencastvideo:useanyvideo', $context, $this->userid);
    }

    /**
     * Whether a series may be used.
     *
     * @param string $seriesid
     * @return bool
     */
    public function can_use_series(string $seriesid): bool {
        if ($seriesid === '') {
            return false;
        }
        return $this->is_unlimited() || isset($this->own_series()[$seriesid]) || $this->has_opencast_role($seriesid);
    }

    /**
     * Whether recordings may be added to a series.
     *
     * Showing a series in a course is not enough: a new recording appears everywhere the series is shown.
     *
     * @param string $seriesid
     * @return bool
     */
    public function can_upload_to_series(string $seriesid): bool {
        if ($seriesid === '') {
            return false;
        }
        return $this->is_unlimited() || isset($this->own_series(true)[$seriesid]) || $this->has_opencast_role($seriesid);
    }

    /**
     * Whether a video may be used: it belongs to an allowed series, or the person has uploaded it.
     *
     * @param string $eventid
     * @return bool
     */
    public function can_use_event(string $eventid): bool {
        global $DB;
        if ($eventid === '') {
            return false;
        }
        if (
            $this->is_unlimited()
            || $DB->record_exists('opencastvideo_uploads', ['oceventid' => $eventid, 'userid' => $this->userid])
        ) {
            return true;
        }
        foreach ($this->own_courses() as $courseid) {
            if ($DB->record_exists('opencastvideo', ['course' => $courseid, 'oceventid' => $eventid])) {
                return true;
            }
        }
        $event = library::get_event($eventid) ?? library::refresh_event($eventid);
        return $event && $this->can_use_series((string) $event->ocseriesid);
    }

    /**
     * Series of this course and of other courses where the person adds videos.
     *
     * @param bool $made Only series that were made by an upload in one of these courses
     * @return string[] Titles by the id of the series, those of this course first
     */
    public function own_series(bool $made = false): array {
        global $DB;
        $courses = $this->own_courses();
        if (!$courses) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT s.id, s.ocseriesid, s.title, s.course
               FROM {opencastvideo_series} s
              WHERE s.course $in AND s.made >= :made
           ORDER BY CASE WHEN s.course = :first THEN 0 ELSE 1 END, s.title, s.id",
            $params + ['first' => $this->courseid, 'made' => (int) $made],
            0,
            1000
        );
        $list = [];
        foreach ($rows as $row) {
            $list[$row->ocseriesid] ??= $row->title;
        }
        return $list;
    }

    /**
     * Courses where the person may add this activity.
     *
     * @return int[]
     */
    private function own_courses(): array {
        global $DB;
        $list = [];
        $sql = 'SELECT DISTINCT s.course FROM {opencastvideo_series} s UNION SELECT DISTINCT o.course FROM {opencastvideo} o';
        if (has_capability('mod/opencastvideo:addinstance', \core\context\course::instance($this->courseid), $this->userid)) {
            $list[] = $this->courseid;
        }
        // Only courses the person is enrolled in are looked at, so the check stays cheap on large sites.
        $enrolled = enrol_get_all_users_courses($this->userid, true, ['id']);
        if ($enrolled) {
            $used = $DB->get_fieldset_sql($sql);
            foreach (array_intersect(array_keys($enrolled), $used) as $courseid) {
                $context = \core\context\course::instance($courseid, IGNORE_MISSING);
                if ($context && has_capability('mod/opencastvideo:addinstance', $context, $this->userid)) {
                    $list[] = (int) $courseid;
                }
            }
        }
        return array_values(array_unique($list));
    }

    /**
     * Whether Opencast lets the person write to the series, by a role with the name of the person.
     *
     * @param string $seriesid
     * @return bool
     */
    private function has_opencast_role(string $seriesid): bool {
        $role = self::opencast_role($this->userid);
        if ($role === '') {
            return false;
        }
        try {
            $acl = \core\di::get(api_client::class)->get_series_acl($seriesid);
        } catch (api_exception) {
            return false;
        }
        foreach ($acl as $entry) {
            $allowed = filter_var($entry['allow'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($allowed && ($entry['action'] ?? '') === 'write' && ($entry['role'] ?? '') === $role) {
                return true;
            }
        }
        return false;
    }

    /**
     * Role of a person in Opencast, from the pattern in the settings.
     *
     * @param int $userid
     * @return string Empty if the site does not use it
     */
    public static function opencast_role(int $userid): string {
        $pattern = trim((string) get_config('mod_opencastvideo', 'userrole'));
        $user = \core_user::get_user($userid, 'id, username');
        if ($pattern === '' || !str_contains($pattern, '{USERNAME}') || !$user) {
            return '';
        }
        return str_replace('{USERNAME}', strtoupper($user->username), $pattern);
    }

    /**
     * Remembers that a series belongs to a course.
     *
     * @param int $courseid
     * @param string $seriesid
     * @param string $title
     * @param int $userid
     * @param bool $made Whether an upload in this course has made it
     */
    public static function remember_series(
        int $courseid,
        string $seriesid,
        string $title,
        int $userid,
        bool $made = false
    ): void {
        global $DB;
        $own = ['course' => $courseid, 'ocseriesid' => $seriesid];
        $title = \core_text::substr($title !== '' ? $title : $seriesid, 0, 255);
        $row = $DB->get_record('opencastvideo_series', $own);
        if ($row) {
            if ($row->title !== $title) {
                $DB->update_record('opencastvideo_series', ['id' => $row->id, 'title' => $title]);
            }
            return;
        }
        try {
            $DB->insert_record('opencastvideo_series', $own + [
                'title' => $title,
                'userid' => $userid,
                'made' => (int) $made,
                'timecreated' => \core\di::get(\core\clock::class)->time(),
            ]);
        } catch (\dml_write_exception $e) {
            // Somebody else has added it at the same moment.
            if (!$DB->record_exists('opencastvideo_series', $own)) {
                throw $e;
            }
        }
    }
}
