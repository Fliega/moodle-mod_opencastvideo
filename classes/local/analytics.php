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
 * Figures about how a video is watched.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analytics {
    /** Learners see the curve of the class only from this many people on, so that nobody can be recognised. */
    public const MIN_PEOPLE = 5;

    /**
     * Figures of one activity as one person may see them.
     *
     * @param activity $activity
     * @param int $userid
     * @param int $groupid 0 for everybody the person may see
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var int */
        private readonly int $userid,
        /** @var int */
        private readonly int $groupid = 0
    ) {
    }

    /**
     * Condition for the learners who count: enrolled, in the visible groups, and not teachers who try the video.
     *
     * @param string $column
     * @return array SQL and parameters
     */
    private function learners(string $column): array {
        [$groups, $params] = groups::sql($this->activity, $this->userid, $column, $this->groupid, false);
        [$all, $allparams] = get_enrolled_sql($this->activity->context, 'mod/opencastvideo:view', 0, true);
        [$staff, $staffparams] = get_enrolled_sql($this->activity->context, 'mod/opencastvideo:viewanalytics');
        return ["$groups AND $column IN ($all) AND $column NOT IN ($staff)", $params + $allparams + $staffparams];
    }

    /**
     * Curves of a video.
     *
     * @param \stdClass $event
     * @return array With people, viewers and plays by piece, and percent
     */
    public function curves(\stdClass $event): array {
        $size = segments::size((int) $event->duration);
        $result = ['people' => 0, 'viewers' => array_fill(0, $size, 0), 'plays' => array_fill(0, $size, 0), 'percent' => 0];
        [$sql, $params] = $this->learners('a.userid');
        self::add_rows($result, $event, "a.opencastvideoid = :aid AND a.oceventid = :eid AND $sql", $params + [
            'aid' => $this->activity->id,
            'eid' => $event->oceventid,
        ]);
        return $result;
    }

    /**
     * Adds stored rows to the curves.
     *
     * @param array $result
     * @param \stdClass $event
     * @param string $where
     * @param array $params
     */
    private static function add_rows(array &$result, \stdClass $event, string $where, array $params): void {
        global $DB;
        $total = 0;
        $rows = $DB->get_recordset_sql(
            "SELECT a.id, a.segments, a.percentwatched FROM {opencastvideo_analytics} a WHERE $where",
            $params
        );
        foreach ($rows as $row) {
            $result['people']++;
            $total += (int) $row->percentwatched;
            foreach ((new segments((string) $row->segments, (int) $event->duration))->counts() as $i => $count) {
                $result['viewers'][$i] += $count ? 1 : 0;
                $result['plays'][$i] += $count;
            }
        }
        $rows->close();
        $result['percent'] = $result['people'] ? (int) round($total / $result['people']) : 0;
    }

    /**
     * How often each part was watched by the whole class, from 0 to 100. Kept for two minutes.
     *
     * @param activity $activity
     * @param \stdClass $event
     * @return int[] Empty if too few people have watched
     */
    public static function class_curve(activity $activity, \stdClass $event): array {
        $cache = \cache::make('mod_opencastvideo', 'heatmaps');
        $key = $activity->id . '_' . sha1($event->oceventid);
        $kept = $cache->get($key);
        if (is_array($kept)) {
            return $kept;
        }
        $size = segments::size((int) $event->duration);
        $result = ['people' => 0, 'viewers' => array_fill(0, $size, 0), 'plays' => array_fill(0, $size, 0), 'percent' => 0];
        self::add_rows($result, $event, 'a.opencastvideoid = :aid AND a.oceventid = :eid', [
            'aid' => $activity->id,
            'eid' => $event->oceventid,
        ]);
        $most = max([0, ...$result['plays']]);
        $curve = [];
        if ($result['people'] >= self::MIN_PEOPLE && $most) {
            $curve = array_map(static fn(int $plays): int => (int) round(100 * $plays / $most), $result['plays']);
        }
        $cache->set($key, $curve);
        return $curve;
    }

    /**
     * Parts that were watched again and again.
     *
     * @param array $curves
     * @param \stdClass $event
     * @return array[] With start, end, and rate as plays by person
     */
    public function peaks(array $curves, \stdClass $event): array {
        $rates = [];
        foreach ($curves['plays'] as $i => $plays) {
            $rates[$i] = $curves['viewers'][$i] ? $plays / $curves['viewers'][$i] : 0;
        }
        $average = $rates ? array_sum($rates) / count($rates) : 0;
        // A part counts when it was seen half as often again as the average, and by more than a few people.
        $least = max(1.3, $average * 1.5);
        $peaks = [];
        $open = null;
        foreach ($rates as $i => $rate) {
            if ($rate < $least || $curves['viewers'][$i] < 2) {
                $open = null;
                continue;
            }
            $open ??= array_push($peaks, ['start' => $i * segments::LENGTH, 'end' => 0, 'rate' => 0]) - 1;
            $peaks[$open]['end'] = min((int) $event->duration, ($i + 1) * segments::LENGTH);
            $peaks[$open]['rate'] = max($peaks[$open]['rate'], round($rate, 1));
        }
        usort($peaks, static fn(array $a, array $b): int => $b['rate'] <=> $a['rate']);
        return array_slice($peaks, 0, 3);
    }

    /**
     * Number of learners who could watch.
     *
     * @return int
     */
    public function count_learners(): int {
        global $DB;
        [$sql, $params] = $this->learners('u.id');
        return $DB->count_records_sql("SELECT COUNT(u.id) FROM {user} u WHERE $sql", $params);
    }

    /**
     * Learners with their progress in a video, those who have not started too.
     *
     * @param string $eventid
     * @param string $order name, percent or time, with "desc" after a space if wanted
     * @param int $from
     * @param int $limit 0 for all
     * @return \stdClass[] User fields with percentwatched, lastposition and lastwatched
     */
    public function rows(string $eventid, string $order = 'name', int $from = 0, int $limit = 0): array {
        global $DB;
        [$sql, $params] = $this->learners('u.id');
        $fields = \core_user\fields::for_userpic()->get_sql('u', false, '', '', false)->selects;
        [$column, $direction] = explode(' ', $order . ' asc');
        $direction = $direction === 'desc' ? 'DESC' : 'ASC';
        $sorts = [
            'name' => "u.lastname $direction, u.firstname $direction",
            'percent' => "COALESCE(a.percentwatched, -1) $direction, u.lastname",
            'time' => "COALESCE(a.timemodified, 0) $direction, u.lastname",
        ];
        return $DB->get_records_sql(
            "SELECT $fields, a.percentwatched, a.lastposition, a.timemodified AS lastwatched
               FROM {user} u
          LEFT JOIN {opencastvideo_analytics} a ON a.userid = u.id AND a.opencastvideoid = :aid AND a.oceventid = :eid
              WHERE $sql
           ORDER BY " . ($sorts[$column] ?? $sorts['name']) . ', u.id',
            $params + ['aid' => $this->activity->id, 'eid' => $eventid],
            $from,
            $limit
        );
    }
}
