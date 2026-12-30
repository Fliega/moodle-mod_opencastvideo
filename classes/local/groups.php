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
 * Who sees whom when groups are separate.
 *
 * Every list, count and message uses this class. A person in no group sees nobody, never everybody.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class groups {
    /**
     * Whether a person is limited to the own groups.
     *
     * @param activity $activity
     * @param int $userid
     * @return bool
     */
    public static function is_limited(activity $activity, int $userid): bool {
        // Moodle gives the mode as a number or as a text, depending on where the activity comes from.
        return (int) groups_get_activity_groupmode($activity->cm) === SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $activity->context, $userid);
    }

    /**
     * Groups of a person that count for this activity.
     *
     * @param activity $activity
     * @param int $userid
     * @return int[]
     */
    public static function own(activity $activity, int $userid): array {
        $groups = groups_get_all_groups($activity->courseid, $userid, (int) $activity->cm->groupingid, 'g.id', false, true);
        return array_map('intval', array_keys($groups));
    }

    /**
     * Condition for the people somebody may see.
     *
     * @param activity $activity
     * @param int $userid Who looks
     * @param string $column Column with the id of the other person
     * @param int $groupid Only this group, 0 for all allowed
     * @param bool $self Whether the own rows are included in any case
     * @return array SQL and parameters
     */
    public static function sql(activity $activity, int $userid, string $column, int $groupid = 0, bool $self = true): array {
        global $DB;
        $limited = self::is_limited($activity, $userid);
        if (!$limited && !$groupid) {
            return ['1 = 1', []];
        }
        $ids = $limited ? self::own($activity, $userid) : [$groupid];
        if ($limited && $groupid) {
            $ids = array_intersect($ids, [$groupid]);
        }
        $own = $self && !$groupid ? "$column = :gself" : '1 = 0';
        $params = $self && !$groupid ? ['gself' => $userid] : [];
        if (!$ids) {
            return ["($own)", $params];
        }
        [$in, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'grp');
        return [
            "($own OR EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = $column AND gm.groupid $in))",
            $params + $inparams,
        ];
    }

    /**
     * Whether somebody may see another person.
     *
     * @param activity $activity
     * @param int $userid Who looks
     * @param int $otherid
     * @return bool
     */
    public static function can_see(activity $activity, int $userid, int $otherid): bool {
        global $DB;
        if ($userid === $otherid || !self::is_limited($activity, $userid)) {
            return true;
        }
        [$sql, $params] = self::sql($activity, $userid, 'u.id');
        return $DB->record_exists_sql("SELECT 1 FROM {user} u WHERE u.id = :other AND $sql", $params + ['other' => $otherid]);
    }
}
