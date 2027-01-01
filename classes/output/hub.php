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

namespace mod_opencastvideo\output;

use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\clock;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\previews;
use mod_opencastvideo\local\progress;
use mod_opencastvideo\local\tokens;

/**
 * All videos of a course: search, where to go on, and one card for each activity.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hub implements \core\output\renderable, \core\output\templatable {
    /** @var activity[] */
    private readonly array $activities;

    /**
     * Hub for one person.
     *
     * @param \stdClass $course
     * @param int $userid
     */
    public function __construct(
        /** @var \stdClass */
        private readonly \stdClass $course,
        /** @var int */
        private readonly int $userid
    ) {
        $activities = activity::visible_in_course($course, $userid);
        $this->activities = array_filter($activities, static fn(activity $activity): bool => !$activity->is_hub());
    }

    /**
     * Whether a person can have a podcast of the course.
     *
     * @param \stdClass $course
     * @param int $userid
     * @return bool
     */
    public static function has_podcast(\stdClass $course, int $userid): bool {
        if (!tokens::podcasts_allowed()) {
            return false;
        }
        foreach (activity::visible_in_course($course, $userid) as $activity) {
            if (!$activity->is_hub() && $activity->record->enablepodcast && $activity->can('usepodcast', $userid)) {
                return true;
            }
        }
        return false;
    }

    #[\Override]
    public function export_for_template(\core\output\renderer_base $output): array {
        $progress = $this->progress();
        $cards = [];
        $latest = null;
        $lengths = [];
        foreach ($this->activities as $activity) {
            $events = array_values(array_filter(
                library::events($activity),
                static fn(\stdClass $event): bool => $event->status !== library::MISSING
            ));
            $rows = $progress[$activity->id] ?? [];
            foreach ($events as $event) {
                $row = $rows[$event->oceventid] ?? null;
                // A video can be in a series and in an activity of its own. It counts once.
                $lengths[$event->oceventid] = $event->status === library::READY ? (int) $event->duration : 0;
                $open = $row && $row->percentwatched < 95 && $row->lastposition > 5 && $event->status === library::READY;
                if ($open && (!$latest || $row->timemodified > $latest['row']->timemodified)) {
                    $latest = ['activity' => $activity, 'event' => $event, 'row' => $row];
                }
            }
            $cards[] = $this->card($activity, $events, $rows);
        }
        return [
            'courseid' => (int) $this->course->id,
            'cards' => $cards,
            'hascards' => (bool) $cards,
            'resume' => $latest ? self::resume($latest) : null,
            'podcast' => self::has_podcast($this->course, $this->userid) && !isguestuser($this->userid),
            'haspodcast' => tokens::has_podcast((int) $this->course->id, $this->userid),
            'total' => get_string(count($lengths) === 1 ? 'hubtotal_one' : 'hubtotal', 'mod_opencastvideo', [
                'videos' => count($lengths),
                'length' => clock::length(array_sum($lengths)),
            ]),
            'hastotal' => (bool) $lengths,
        ];
    }

    /**
     * Watch progress of the person in all activities.
     *
     * @return array Rows by activity and video
     */
    private function progress(): array {
        global $DB;
        $ids = array_map(static fn(activity $activity): int => $activity->id, $this->activities);
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_values($ids));
        $params[] = $this->userid;
        $list = [];
        foreach ($DB->get_records_select('opencastvideo_analytics', "opencastvideoid $in AND userid = ?", $params) as $row) {
            $list[$row->opencastvideoid][$row->oceventid] = $row;
        }
        return $list;
    }

    /**
     * Card of one activity.
     *
     * @param activity $activity
     * @param \stdClass[] $events
     * @param \stdClass[] $rows
     * @return array
     */
    private function card(activity $activity, array $events, array $rows): array {
        $percent = progress::overall($events, $rows);
        $ready = array_filter($events, static fn(\stdClass $event): bool => $event->status === library::READY);
        $seconds = array_sum(array_column($ready, 'duration'));
        $first = $ready ? reset($ready) : null;
        $section = get_section_name($this->course, $activity->cm->get_section_info());
        $goal = (int) $activity->record->completionwatchpct ?: 95;
        return [
            'name' => $activity->name(),
            'section' => html_entity_decode($section, ENT_QUOTES),
            'url' => $activity->url()->out(false),
            'image' => $first ? previews::url($activity, $first) : '',
            'length' => $seconds ? clock::length((int) $seconds) : '',
            'count' => count($events) > 1 ? get_string('videocount', 'mod_opencastvideo', count($events)) : '',
            'percent' => $percent,
            'started' => $percent > 0,
            'done' => $percent >= $goal,
            'presenter' => $first->presenter ?? '',
            'date' => $first && $first->timestart ? userdate($first->timestart, get_string('strftimedate', 'core_langconfig')) : '',
            'processing' => (bool) array_filter($events, static fn(\stdClass $e): bool => $e->status === library::PROCESSING),
            'hidden' => !$activity->cm->visible,
            'videos' => count($events) > 1 ? array_map(static fn(\stdClass $event): array => [
                'title' => $event->title,
                'url' => $activity->url('view', ['e' => $event->oceventid])->out(false),
                'length' => $event->duration ? clock::text((int) $event->duration) : '',
            ], array_slice($events, 0, 4)) : [],
            'more' => count($events) > 4 ? get_string('morevideos', 'mod_opencastvideo', count($events) - 4) : '',
        ];
    }

    /**
     * Video the person has watched last and not finished.
     *
     * @param array $latest
     * @return array
     */
    private static function resume(array $latest): array {
        $event = $latest['event'];
        $row = $latest['row'];
        return [
            'title' => $event->title,
            'activity' => $latest['activity']->name(),
            'url' => $latest['activity']->url('view', ['e' => $event->oceventid, 't' => $row->lastposition])->out(false),
            'image' => previews::url($latest['activity'], $event),
            'percent' => (int) $row->percentwatched,
            'position' => get_string('resumeat', 'mod_opencastvideo', clock::text((int) $row->lastposition)),
            'left' => get_string('timeleft', 'mod_opencastvideo', clock::length(max(0, $event->duration - $row->lastposition))),
        ];
    }
}
