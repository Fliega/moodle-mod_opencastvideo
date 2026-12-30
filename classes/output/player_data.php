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
use mod_opencastvideo\local\enrichment;
use mod_opencastvideo\local\index;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\manifest;
use mod_opencastvideo\local\progress;
use mod_opencastvideo\opencast\url_signer;

/**
 * Everything the player page needs about one video.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class player_data {
    /**
     * Data of a video in an activity.
     *
     * @param activity $activity
     * @param \stdClass $event Row of the video
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var \stdClass */
        private \stdClass $event
    ) {
    }

    /**
     * Streams, captions and chapters. This part is the same for guests.
     *
     * @param array $link Parameters that open files for somebody without a login
     * @return array
     */
    public function video(array $link = []): array {
        $episode = library::episode($this->event->oceventid);
        $this->event = library::get_event($this->event->oceventid) ?? $this->event;
        $data = [
            'id' => $this->event->oceventid,
            'title' => $this->event->title,
            'status' => $episode ? $this->event->status : library::MISSING,
            'duration' => (int) $this->event->duration,
        ];
        if (!$episode || $this->event->status !== library::READY) {
            return $data;
        }
        index::ensure($this->event);
        $audio = manifest::audio($episode);
        $signer = \core\di::get(url_signer::class);
        return $data + [
            'manifest' => manifest::build($this->activity, $this->event, $episode, $link),
            'audio' => $audio ? ['url' => $signer->sign($audio['url']), 'type' => $audio['type']] : null,
            'hasvideo' => (bool) $episode['streams'],
            'chapters' => chapters::get($this->activity->id, $this->event->oceventid),
        ];
    }

    /**
     * What belongs to the person and to the class.
     *
     * @param int $userid
     * @return array
     */
    public function personal(int $userid): array {
        $progress = new progress($this->activity, $userid);
        $own = $progress->row($this->event->oceventid);
        $interactions = new interactions($this->activity, $userid);
        $record = $this->activity->record;
        return [
            'position' => (int) ($own->lastposition ?? 0),
            'watched' => (string) ($own->segments ?? ''),
            'percent' => $progress->percent(),
            'polls' => $interactions->polls($this->event->oceventid),
            'moments' => $record->enablemoments ? $interactions->moments($this->event) : [],
            'curve' => $record->enablemoments ? analytics::class_curve($this->activity, $this->event) : [],
            'summary' => $this->summary(),
            'cards' => $this->cards(),
        ];
    }

    /**
     * Released summary.
     *
     * @return array|null
     */
    private function summary(): ?array {
        foreach (enrichment::get($this->activity->id, $this->event->oceventid) as $row) {
            if ($row->type === enrichment::SUMMARY) {
                $summary = enrichment::parse_summary($row->content);
                // A model sometimes names a time after the end of the video.
                $duration = (int) $this->event->duration;
                $known = static fn(array $point): bool => $point['seconds'] < $duration;
                return ['points' => array_values(array_filter($summary['points'], $known))] + $summary;
            }
        }
        return null;
    }

    /**
     * Released cards.
     *
     * @return array[]
     */
    private function cards(): array {
        foreach (enrichment::get($this->activity->id, $this->event->oceventid) as $row) {
            if ($row->type === enrichment::CARDS) {
                return enrichment::parse_cards($row->content);
            }
        }
        return [];
    }
}
