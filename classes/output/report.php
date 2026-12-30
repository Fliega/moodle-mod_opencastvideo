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
use mod_opencastvideo\local\analytics;
use mod_opencastvideo\local\chapters;
use mod_opencastvideo\local\clock;
use mod_opencastvideo\local\index;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\segments;

/**
 * Figures about a video: where the class stays, comes back or leaves, and how far each learner is.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report implements \core\output\renderable, \core\output\templatable {
    /** Learners on one page. */
    public const PAGE_SIZE = 50;

    /** @var analytics */
    private readonly analytics $analytics;

    /**
     * Report for one teacher.
     *
     * @param activity $activity
     * @param \stdClass|null $event Row of the video, null if there is none
     * @param int $userid
     * @param int $groupid 0 for everybody the teacher may see
     * @param string $order
     * @param int $page
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var \stdClass|null */
        private readonly ?\stdClass $event,
        /** @var int */
        private readonly int $userid,
        /** @var int */
        private readonly int $groupid = 0,
        /** @var string */
        private readonly string $order = 'name',
        /** @var int */
        private readonly int $page = 0
    ) {
        $this->analytics = new analytics($activity, $userid, $groupid);
    }

    #[\Override]
    public function export_for_template(\core\output\renderer_base $output): array {
        $videos = $this->activity->is_hub() ? [] : array_values(library::events($this->activity));
        $data = [
            'cmid' => (int) $this->activity->cm->id,
            'videos' => count($videos) > 1 ? array_map(fn(\stdClass $event): array => [
                'title' => $event->title,
                'url' => $this->activity->url('report', ['e' => $event->oceventid, 'group' => $this->groupid])->out(false),
                'selected' => $event->oceventid === $this->event?->oceventid,
            ], $videos) : null,
            'empty' => !$this->event || !$this->event->duration,
        ];
        if ($data['empty']) {
            return $data;
        }
        $curves = $this->analytics->curves($this->event);
        $learners = $this->analytics->count_learners();
        return $data + [
            'title' => $this->event->title,
            'cards' => $this->cards($curves, $learners),
            'chart' => $curves['people'] ? $this->chart($curves) : null,
            'peaks' => $this->peaks($curves),
            'polls' => $this->polls(),
            'learners' => $this->learners($output, $learners),
            'haslearners' => $learners > 0,
            'paging' => $output->render(new \core\output\paging_bar($learners, $this->page, self::PAGE_SIZE, $this->url())),
            'exporturl' => $this->url()->out(false, ['download' => 1, 'sesskey' => sesskey()]),
        ];
    }

    /**
     * Address of this report.
     *
     * @return \core\url
     */
    private function url(): \core\url {
        $params = ['e' => $this->event->oceventid, 'group' => $this->groupid, 'order' => $this->order];
        return $this->activity->url('report', $params);
    }

    /**
     * Figures at the top.
     *
     * @param array $curves
     * @param int $learners
     * @return array[]
     */
    private function cards(array $curves, int $learners): array {
        $last = $curves['viewers'] ? end($curves['viewers']) : 0;
        $share = static fn(int $part, int $all): string => ($all ? (int) round(100 * $part / $all) : 0) . '%';
        $questions = (new interactions($this->activity, $this->userid))->questions($this->event->oceventid);
        $open = count(array_filter($questions, static fn(array $question): bool => !$question['row']->resolved));
        return [
            ['value' => $curves['people'] . ' / ' . $learners, 'label' => get_string('report_started', 'mod_opencastvideo')],
            ['value' => $curves['percent'] . '%', 'label' => get_string('report_average', 'mod_opencastvideo')],
            ['value' => $share($last, $curves['people']), 'label' => get_string('report_end', 'mod_opencastvideo')],
            ['value' => (string) $open, 'label' => get_string('report_questions', 'mod_opencastvideo')],
        ];
    }

    /**
     * Curves as paths of a drawing that is 1000 wide and 200 high.
     *
     * @param array $curves
     * @return array
     */
    private function chart(array $curves): array {
        $duration = (int) $this->event->duration;
        $plays = $curves['plays'];
        $most = max(1, ...$plays, ...[$curves['people']]);
        $draw = static function (array $values) use ($most): string {
            $width = 1000 / count($values);
            $path = '';
            foreach (array_values($values) as $i => $value) {
                $y = round(200 - 190 * $value / $most, 1);
                $path .= ($i ? 'L' : 'M') . round($i * $width, 1) . ',' . $y . ' L' . round(($i + 1) * $width, 1) . ',' . $y . ' ';
            }
            return $path;
        };
        $marks = [];
        foreach (chapters::get($this->activity->id, $this->event->oceventid) as $chapter) {
            $marks[] = [
                'left' => round(100 * $chapter['seconds'] / $duration, 2),
                'title' => $chapter['title'],
                'time' => clock::text($chapter['seconds']),
            ];
        }
        $steps = [];
        foreach ([0, 25, 50, 75, 100] as $part) {
            $steps[] = ['left' => $part, 'time' => clock::text(intdiv($duration * $part, 100))];
        }
        // The table says the same for people who cannot see the drawing.
        $rows = [];
        $count = count($plays);
        $size = max(1, (int) ceil($count / 12));
        for ($i = 0; $i < $count; $i += $size) {
            $rows[] = [
                'from' => clock::text($i * segments::LENGTH),
                'to' => clock::text(min($duration, ($i + $size) * segments::LENGTH)),
                'viewers' => (int) round(array_sum(array_slice($curves['viewers'], $i, $size)) / min($size, $count - $i)),
                'plays' => (int) round(array_sum(array_slice($plays, $i, $size)) / min($size, $count - $i)),
            ];
        }
        $viewers = $draw($curves['viewers']);
        return [
            'viewers' => $viewers . 'L1000,200 L0,200 Z',
            'plays' => $draw($plays),
            'most' => $most,
            'marks' => $marks,
            'steps' => $steps,
            'rows' => $rows,
        ];
    }

    /**
     * Parts that were watched again and again, with what is said there.
     *
     * @param array $curves
     * @return array[]
     */
    private function peaks(array $curves): array {
        $peaks = $this->analytics->peaks($curves, $this->event);
        if (!$peaks) {
            return [];
        }
        $cues = index::cues($this->event->oceventid, index::languages($this->event->oceventid)[0] ?? '');
        $list = [];
        foreach ($peaks as $peak) {
            $said = array_filter($cues, static fn(array $cue): bool => (
                $cue['end'] > $peak['start'] * 1000 && $cue['start'] < $peak['end'] * 1000
            ));
            $url = $this->activity->url('view', ['e' => $this->event->oceventid, 't' => $peak['start']]);
            $list[] = [
                'time' => clock::text($peak['start']) . ' – ' . clock::text($peak['end']),
                'rate' => get_string('report_rate', 'mod_opencastvideo', format_float($peak['rate'], 1)),
                'text' => shorten_text(implode(' ', array_column($said, 'text')), 180),
                'url' => $url->out(false),
            ];
        }
        return $list;
    }

    /**
     * Results of the polls.
     *
     * @return array[]
     */
    private function polls(): array {
        $list = [];
        foreach ((new interactions($this->activity, $this->userid))->polls($this->event->oceventid, $this->groupid) as $poll) {
            $counts = $poll['counts'] ?? array_fill(0, count($poll['options']), 0);
            $all = array_sum($counts);
            $options = [];
            foreach ($poll['options'] as $i => $option) {
                $percent = $all ? (int) round(100 * $counts[$i] / $all) : 0;
                $options[] = ['text' => $option, 'count' => $counts[$i], 'percent' => $percent];
            }
            $list[] = [
                'time' => clock::text($poll['seconds']),
                'text' => $poll['text'],
                'options' => $options,
                'votes' => get_string('poll_votes', 'mod_opencastvideo', $all),
            ];
        }
        return $list;
    }

    /**
     * Learners of one page with their progress.
     *
     * @param \core\output\renderer_base $output
     * @param int $count
     * @return array
     */
    private function learners(\core\output\renderer_base $output, int $count): array {
        $from = min($this->page, intdiv(max(0, $count - 1), self::PAGE_SIZE)) * self::PAGE_SIZE;
        $rows = [];
        foreach ($this->analytics->rows($this->event->oceventid, $this->order, $from, self::PAGE_SIZE) as $user) {
            $rows[] = [
                'name' => fullname($user, has_capability('moodle/site:viewfullnames', $this->activity->context, $this->userid)),
                'url' => (new \core\url('/user/view.php', ['id' => $user->id, 'course' => $this->activity->courseid]))->out(false),
                'picture' => $output->render(new \core\output\user_picture($user)),
                'percent' => (int) $user->percentwatched,
                'started' => $user->percentwatched !== null,
                'position' => $user->percentwatched !== null ? clock::text((int) $user->lastposition) : '',
                'time' => $user->lastwatched ? userdate(
                    (int) $user->lastwatched,
                    get_string('strftimedatetimeshort', 'core_langconfig')
                ) : '',
            ];
        }
        $sorts = [];
        foreach (['name' => 'fullnameuser', 'percent' => '', 'time' => ''] as $column => $core) {
            $current = str_starts_with($this->order, $column);
            $descending = $current && str_ends_with($this->order, ' desc');
            $next = $column . ($current ? ($descending ? '' : ' desc') : ($column === 'name' ? '' : ' desc'));
            $sorts[$column] = [
                'text' => $core ? get_string($core) : get_string("report_$column", 'mod_opencastvideo'),
                'url' => $this->url()->out(false, ['order' => $next]),
                'state' => $current ? ($descending ? 'descending' : 'ascending') : 'none',
                'icon' => $current ? ($descending ? 'arrow-down' : 'arrow-up') : '',
            ];
        }
        return ['rows' => $rows, 'sort' => $sorts];
    }
}
