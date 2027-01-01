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
 * Watch progress of one person in one activity.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /** Fastest speed of the player. */
    public const MAX_SPEED = 2;
    /** Pieces that are accepted in addition, for uneven timers. */
    private const ALLOWANCE = 3;
    /** Pieces of the first report. The player sends it after 20 seconds, which are four pieces at double speed. */
    private const FIRST = 4;

    /**
     * Progress of a person.
     *
     * @param activity $activity
     * @param int $userid
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var int */
        private readonly int $userid
    ) {
    }

    /**
     * Saves what the player reports.
     *
     * More pieces than somebody can have watched since the last report are not accepted.
     *
     * @param \stdClass $event Row of the video
     * @param int $position Seconds
     * @param int[] $pieces Numbers of the pieces that were watched since the last report
     * @return int Percent watched
     */
    public function report(\stdClass $event, int $position, array $pieces): int {
        global $DB;
        $duration = (int) $event->duration;
        $lock = \core\lock\lock_config::get_lock_factory('mod_opencastvideo')
            ->get_lock("progress_{$this->activity->id}_{$this->userid}", 5);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'mod_opencastvideo');
        }
        try {
            $now = \core\di::get(\core\clock::class)->time();
            $row = $this->row($event->oceventid) ?: (object) [
                'opencastvideoid' => $this->activity->id,
                'userid' => $this->userid,
                'oceventid' => $event->oceventid,
                'percentwatched' => 0,
                'segments' => '',
                'timecreated' => $now,
                'timemodified' => 0,
            ];
            $segments = new segments((string) $row->segments, $duration);
            $before = (int) $row->percentwatched;
            $segments->add($this->plausible($pieces, $row, $segments, $now));
            $row->segments = (string) $segments;
            // A video that was cut again must not take away what somebody has reached.
            $row->percentwatched = max($before, $segments->percent());
            $row->lastposition = max(0, min($duration, $position));
            $row->timemodified = $now;
            if (empty($row->id)) {
                $DB->insert_record('opencastvideo_analytics', $row);
            } else {
                $DB->update_record('opencastvideo_analytics', $row);
            }
        } finally {
            $lock->release();
        }
        if ($row->percentwatched > $before) {
            $this->publish();
        }
        return $row->percentwatched;
    }

    /**
     * Pieces that fit into the time since the last report, and new ones only as many as fit into the time since the first. Else
     * many reports in a row would add up to a video that nobody has watched.
     *
     * @param array $pieces
     * @param \stdClass $row
     * @param segments $segments
     * @param int $now
     * @return int[]
     */
    private function plausible(array $pieces, \stdClass $row, segments $segments, int $now): array {
        $fits = static fn(int $seconds): int => (int) ceil(max(0, $seconds) * self::MAX_SPEED / segments::LENGTH);
        $most = $row->timemodified ? $fits(min($now - (int) $row->timemodified, HOURSECS)) + self::ALLOWANCE : self::FIRST;
        $pieces = array_slice(array_values(array_unique(array_map('intval', $pieces))), 0, $most);
        $counts = $segments->counts();
        $room = $fits($now - (int) $row->timecreated) + self::FIRST - count(array_filter($counts));
        return array_filter($pieces, static function (int $piece) use ($counts, &$room): bool {
            return !empty($counts[$piece]) || $room-- > 0;
        });
    }

    /**
     * Stored progress for a video.
     *
     * @param string $eventid
     * @return \stdClass|null
     */
    public function row(string $eventid): ?\stdClass {
        global $DB;
        $own = ['opencastvideoid' => $this->activity->id, 'userid' => $this->userid, 'oceventid' => $eventid];
        return $DB->get_record('opencastvideo_analytics', $own) ?: null;
    }

    /**
     * Stored progress for all videos of the activity.
     *
     * @return \stdClass[] By the id of the video
     */
    public function rows(): array {
        global $DB;
        $own = ['opencastvideoid' => $this->activity->id, 'userid' => $this->userid];
        $list = [];
        foreach ($DB->get_records('opencastvideo_analytics', $own) as $row) {
            $list[$row->oceventid] = $row;
        }
        return $list;
    }

    /**
     * Share of the whole activity that was watched. In a series, long videos count more than short ones.
     *
     * @return int Percent
     */
    public function percent(): int {
        return self::overall(library::events($this->activity), $this->rows());
    }

    /**
     * Share of several videos.
     *
     * @param \stdClass[] $events
     * @param \stdClass[] $rows Progress by the id of the video
     * @return int Percent
     */
    public static function overall(array $events, array $rows): int {
        $total = 0;
        $watched = 0;
        foreach ($events as $event) {
            if ($event->status !== library::READY || !$event->duration) {
                continue;
            }
            $total += $event->duration;
            $watched += $event->duration * (int) ($rows[$event->oceventid]->percentwatched ?? 0) / 100;
        }
        return $total ? (int) floor(100 * $watched / $total + 0.000001) : 0;
    }

    /**
     * Sends the new state to completion and to the gradebook.
     */
    private function publish(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        if ($this->activity->is_hub()) {
            return;
        }
        if ((int) $this->activity->record->grade !== 0) {
            require_once($CFG->dirroot . '/mod/opencastvideo/lib.php');
            opencastvideo_update_grades($this->activity->record, $this->userid);
        }
        $completion = new \completion_info($this->activity->cm->get_course());
        if (
            $this->activity->record->completionwatchpct
            && $completion->is_enabled($this->activity->cm) == COMPLETION_TRACKING_AUTOMATIC
        ) {
            $completion->update_state($this->activity->cm, COMPLETION_COMPLETE, $this->userid);
        }
    }
}
