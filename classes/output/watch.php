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

/**
 * Page where a video is watched.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class watch implements \core\output\renderable, \core\output\templatable {
    /**
     * Page for one person.
     *
     * @param activity $activity
     * @param \stdClass|null $event Row of the video, null if there is none
     * @param int $userid
     * @param int $time Position from the address, -1 for none
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var \stdClass|null */
        private readonly ?\stdClass $event,
        /** @var int */
        private readonly int $userid,
        /** @var int */
        private readonly int $time = -1
    ) {
    }

    #[\Override]
    public function export_for_template(\core\output\renderer_base $output): array {
        $events = library::events($this->activity);
        $progress = new progress($this->activity, $this->userid);
        $rows = $progress->rows();
        $record = $this->activity->record;
        $canupload = $this->activity->can('manage')
            && has_capability('mod/opencastvideo:upload', \core\context\course::instance($this->activity->courseid));
        $data = [
            'cmid' => (int) $this->activity->cm->id,
            'studiourl' => $this->activity->can('manage') ? $this->activity->url('studio')->out(false) : '',
            'canupload' => $canupload,
        ];
        if (!$this->event) {
            $settings = new \core\url('/course/modedit.php', ['update' => $this->activity->cm->id]);
            // Templates have a global value with the name "config". It must not shine through.
            return $data + [
                'empty' => true,
                // A recording was chosen, but Opencast does not have it (any more).
                'lost' => (string) $record->oceventid !== '',
                'config' => '{}',
                'settingsurl' => $data['studiourl'] ? $settings->out(false) : '',
            ];
        }
        $percent = progress::overall($events, $rows);
        return $data + [
            'video' => $this->video($percent),
            'config' => json_encode($this->config($events), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'series' => count($events) > 1 ? $this->playlist($events, $rows) : null,
            'participate' => $this->activity->can('participate') && !isguestuser(),
            'qa' => (bool) $record->enableqa,
            'moments' => (bool) $record->enablemoments,
            'silence' => (bool) $record->enablesilenceskip,
        ];
    }

    /**
     * Data for the head of the page.
     *
     * @param int $percent
     * @return array
     */
    private function video(int $percent): array {
        $event = $this->event;
        $goal = (int) $this->activity->record->completionwatchpct;
        return [
            'title' => $event->title,
            'differs' => $event->title !== $this->activity->name(),
            'presenter' => (string) $event->presenter,
            'length' => $event->duration ? clock::length((int) $event->duration) : '',
            'date' => $event->timestart ? userdate($event->timestart, get_string('strftimedate', 'core_langconfig')) : '',
            'image' => previews::url($this->activity, $event),
            'percent' => $percent,
            'goal' => $goal,
            'goaltext' => $goal ? get_string('watchgoal', 'mod_opencastvideo', $goal) : '',
            'ready' => $event->status === library::READY,
            'processing' => $event->status === library::PROCESSING,
            'manager' => $this->activity->can('manage'),
        ];
    }

    /**
     * Settings for the script.
     *
     * @param \stdClass[] $events
     * @return array
     */
    private function config(array $events): array {
        $next = null;
        foreach (array_values($events) as $i => $event) {
            $following = array_values($events)[$i + 1] ?? null;
            if ($event->oceventid === $this->event->oceventid && $following && $following->status === library::READY) {
                $url = $this->activity->url('view', ['e' => $following->oceventid])->out(false);
                $next = ['title' => $following->title, 'url' => $url];
            }
        }
        $user = \core_user::get_user($this->userid);
        return [
            'cmid' => (int) $this->activity->cm->id,
            'eventid' => $this->event->oceventid,
            'time' => $this->time,
            'goal' => (int) $this->activity->record->completionwatchpct,
            'track' => !isguestuser() && $this->activity->can('view'),
            'participate' => $this->activity->can('participate') && !isguestuser(),
            'answer' => $this->activity->can('answer'),
            'name' => fullname($user),
            'next' => $next,
            'watchurl' => $this->activity->url('view', ['e' => $this->event->oceventid])->out(false),
        ];
    }

    /**
     * Other videos of the series.
     *
     * @param \stdClass[] $events
     * @param \stdClass[] $rows
     * @return array[]
     */
    private function playlist(array $events, array $rows): array {
        $list = [];
        foreach (array_values($events) as $i => $event) {
            $percent = (int) ($rows[$event->oceventid]->percentwatched ?? 0);
            $list[] = [
                'number' => $i + 1,
                'title' => $event->title,
                'url' => $this->activity->url('view', ['e' => $event->oceventid])->out(false),
                'image' => previews::url($this->activity, $event),
                'length' => $event->duration ? clock::text((int) $event->duration) : '',
                'percent' => $percent,
                'started' => $percent > 0,
                'done' => $percent >= 95,
                'current' => $event->oceventid === $this->event->oceventid,
                'processing' => $event->status === library::PROCESSING,
            ];
        }
        return $list;
    }
}
