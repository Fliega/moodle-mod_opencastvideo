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

namespace mod_opencastvideo\external;

use core_external\external_description;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_opencastvideo\local\index;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\manifest;
use mod_opencastvideo\local\progress;
use mod_opencastvideo\opencast\url_signer;
use mod_opencastvideo\output\player_data;

/**
 * Web services of the player.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class player extends base {
    /**
     * Parameters of get_video.
     *
     * @return external_function_parameters
     */
    public static function get_video_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
        ]);
    }

    /**
     * Gives everything the player needs.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @return array
     */
    public static function get_video(int $cmid, string $eventid): array {
        global $USER;
        [$cmid, $eventid] = self::check('get_video', [$cmid, $eventid]);
        $activity = self::open($cmid);
        $data = new player_data($activity, self::video($activity, $eventid));
        $video = $data->video();
        if ($video['status'] === library::READY) {
            $video += $data->personal((int) $USER->id);
        }
        return ['json' => json_encode($video, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }

    /**
     * Result of get_video.
     *
     * @return external_description
     */
    public static function get_video_returns(): external_description {
        return new external_single_structure(['json' => new external_value(PARAM_RAW, 'Data of the player as JSON')]);
    }

    /**
     * Parameters of get_transcript.
     *
     * @return external_function_parameters
     */
    public static function get_transcript_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'lang' => new external_value(PARAM_ALPHANUMEXT, 'Language of the captions, empty for the first', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Gives the spoken words and the slides.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param string $lang Language of the captions, empty for the first
     * @return array
     */
    public static function get_transcript(int $cmid, string $eventid, string $lang = ''): array {
        [$cmid, $eventid, $lang] = self::check('get_transcript', [$cmid, $eventid, $lang]);
        $activity = self::open($cmid);
        $event = self::video($activity, $eventid);
        index::ensure($event);
        $languages = manifest::languages($activity, $event);
        $lang = isset($languages[$lang]) ? $lang : (string) array_key_first($languages);
        $list = [];
        foreach ($languages as $code => $name) {
            $list[] = ['code' => (string) $code, 'name' => $name];
        }
        return [
            'lang' => $lang,
            'languages' => $list,
            'cues' => $languages ? manifest::cues($activity, $event, $lang) : [],
            'slides' => self::slides($event),
        ];
    }

    /**
     * Result of get_transcript.
     *
     * @return external_description
     */
    public static function get_transcript_returns(): external_description {
        return new external_single_structure([
            'lang' => new external_value(PARAM_RAW, 'Language of the captions'),
            'languages' => new external_multiple_structure(new external_single_structure([
                'code' => new external_value(PARAM_RAW, 'Code'),
                'name' => new external_value(PARAM_RAW, 'Name'),
            ])),
            'cues' => new external_multiple_structure(new external_single_structure([
                'start' => new external_value(PARAM_INT, 'Start in milliseconds'),
                'end' => new external_value(PARAM_INT, 'End in milliseconds'),
                'text' => new external_value(PARAM_RAW, 'Plain text'),
            ])),
            'slides' => new external_multiple_structure(new external_single_structure([
                'start' => new external_value(PARAM_INT, 'Start in milliseconds'),
                'text' => new external_value(PARAM_RAW, 'Plain text'),
                'url' => new external_value(PARAM_RAW, 'Address of the image'),
            ])),
        ]);
    }

    /**
     * Slides with their texts and signed addresses.
     *
     * @param \stdClass $event
     * @return array[]
     */
    private static function slides(\stdClass $event): array {
        $images = [];
        foreach (library::episode($event->oceventid)['slides'] ?? [] as $slide) {
            $images[$slide['start']] = $slide['url'];
        }
        $signer = \core\di::get(url_signer::class);
        $list = [];
        foreach (index::slide_texts($event->oceventid) as $slide) {
            $near = array_filter(array_keys($images), static fn(int $start): bool => $start <= $slide['start'] + 1000);
            if ($near) {
                $url = $signer->sign($images[max($near)]);
                $list[] = ['start' => $slide['start'], 'text' => $slide['text'], 'url' => $url];
            }
        }
        return $list;
    }

    /**
     * Parameters of save_progress.
     *
     * @return external_function_parameters
     */
    public static function save_progress_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'position' => new external_value(PARAM_INT, 'Position in seconds'),
            'pieces' => new external_multiple_structure(new external_value(PARAM_INT, 'Number of a piece of ten seconds')),
        ]);
    }

    /**
     * Saves which parts were watched.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $position Position in seconds
     * @param array[] $pieces Watched pieces
     * @return array
     */
    public static function save_progress(int $cmid, string $eventid, int $position, array $pieces): array {
        global $USER;
        [$cmid, $eventid, $position, $pieces] = self::check('save_progress', [$cmid, $eventid, $position, $pieces]);
        $activity = self::open($cmid);
        $event = self::video($activity, $eventid);
        if (isguestuser()) {
            return ['percent' => 0, 'overall' => 0];
        }
        $progress = new progress($activity, (int) $USER->id);
        return ['percent' => $progress->report($event, $position, $pieces), 'overall' => $progress->percent()];
    }

    /**
     * Result of save_progress.
     *
     * @return external_description
     */
    public static function save_progress_returns(): external_description {
        return new external_single_structure([
            'percent' => new external_value(PARAM_INT, 'Watched share of the video'),
            'overall' => new external_value(PARAM_INT, 'Watched share of the activity'),
        ]);
    }

    /**
     * Parameters of toggle_moment.
     *
     * @return external_function_parameters
     */
    public static function toggle_moment_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'seconds' => new external_value(PARAM_INT, 'Position in seconds'),
        ]);
    }

    /**
     * Marks a key moment, or takes the mark away.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $seconds Position in seconds
     * @return array
     */
    public static function toggle_moment(int $cmid, string $eventid, int $seconds): array {
        global $USER;
        [$cmid, $eventid, $seconds] = self::check('toggle_moment', [$cmid, $eventid, $seconds]);
        $activity = self::open($cmid, 'participate');
        $event = self::video($activity, $eventid);
        $interactions = new interactions($activity, (int) $USER->id);
        $marked = $interactions->toggle_moment($event, $seconds);
        return ['marked' => $marked, 'moments' => $interactions->moments($event)];
    }

    /**
     * Result of toggle_moment.
     *
     * @return external_description
     */
    public static function toggle_moment_returns(): external_description {
        return new external_single_structure([
            'marked' => new external_value(PARAM_BOOL, 'Whether it is marked now'),
            'moments' => new external_multiple_structure(new external_single_structure([
                'seconds' => new external_value(PARAM_INT, 'Position in seconds'),
                'votes' => new external_value(PARAM_INT, 'Number of people'),
                'own' => new external_value(PARAM_BOOL, 'Whether the present person has marked it'),
            ])),
        ]);
    }

    /**
     * Parameters of answer_poll.
     *
     * @return external_function_parameters
     */
    public static function answer_poll_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'eventid' => self::eventid(),
            'id' => new external_value(PARAM_INT, 'Id of the poll'),
            'choice' => new external_value(PARAM_INT, 'Number of the answer, from 0'),
        ]);
    }

    /**
     * Answers a poll.
     *
     * @param int $cmid Course module id
     * @param string $eventid Id of the video
     * @param int $id Id of the poll
     * @param int $choice Number of the answer, from 0
     * @return array
     */
    public static function answer_poll(int $cmid, string $eventid, int $id, int $choice): array {
        global $USER;
        [$cmid, $eventid, $id, $choice] = self::check('answer_poll', [$cmid, $eventid, $id, $choice]);
        $activity = self::open($cmid, 'participate');
        $event = self::video($activity, $eventid);
        $interactions = new interactions($activity, (int) $USER->id);
        $interactions->answer_poll($id, $choice);
        $polls = array_column($interactions->polls($event->oceventid), 'counts', 'id');
        return ['counts' => $polls[$id] ?? []];
    }

    /**
     * Result of answer_poll.
     *
     * @return external_description
     */
    public static function answer_poll_returns(): external_description {
        return new external_single_structure([
            'counts' => new external_multiple_structure(new external_value(PARAM_INT, 'Votes for an answer')),
        ]);
    }
}
