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

use mod_opencastvideo\opencast\url_signer;

/**
 * Data for the player: signed addresses of the streams, slides, captions and chapters.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manifest {
    /**
     * Manifest in the format of Paella Player.
     *
     * @param activity $activity
     * @param \stdClass $event Row of the video
     * @param array $episode Files of the video
     * @param array $link Parameters that open files for somebody without a login
     * @return array
     */
    public static function build(activity $activity, \stdClass $event, array $episode, array $link = []): array {
        $signer = \core\di::get(url_signer::class);
        $query = ($link ?: ['id' => $activity->cm->id]) + ['e' => $event->oceventid];
        $captions = [];
        foreach (self::languages($activity, $event) as $lang => $name) {
            $url = new \core\url('/mod/opencastvideo/captions.php', $query + ['lang' => $lang]);
            $captions[] = [
                'id' => 'c' . count($captions),
                'format' => 'vtt',
                'lang' => $lang,
                'text' => $name,
                'url' => $url->out(false),
            ];
        }
        $frames = [];
        foreach ($episode['slides'] as $slide) {
            $url = $signer->sign($slide['url']);
            $time = intdiv($slide['start'], 1000);
            $frames[] = ['id' => "frame_$time", 'mimetype' => 'image/jpeg', 'time' => $time, 'url' => $url, 'thumb' => $url];
        }
        return [
            'metadata' => [
                // The player puts texts into the page as they are.
                'title' => str_replace(['<', '>'], '', $event->title),
                'duration' => (int) $event->duration,
                'preview' => (new \core\url('/mod/opencastvideo/preview.php', $query))->out(false),
            ],
            'streams' => self::streams($episode['streams'], $signer),
            'captions' => $captions,
            'frameList' => ['targetContent' => 'presentation', 'frames' => $frames],
            'chapters' => ['chapterList' => []],
        ];
    }

    /**
     * Video streams with signed addresses.
     *
     * @param array[] $streams
     * @param url_signer $signer
     * @return array[]
     */
    private static function streams(array $streams, url_signer $signer): array {
        $adaptive = (bool) get_config('mod_opencastvideo', 'preferhls');
        $main = null;
        foreach ($streams as $i => $stream) {
            $main ??= $stream['audio'] ? $i : null;
        }
        $list = [];
        foreach ($streams as $i => $stream) {
            $type = $stream['hls'] && ($adaptive || !$stream['mp4']) ? 'hls' : 'mp4';
            $sources = array_map(static fn(array $source): array => [
                'src' => $signer->sign($source['url']),
                'mimetype' => $source['type'],
                'res' => ['w' => $source['width'], 'h' => $source['height']],
            ], $stream[$type]);
            $list[] = [
                'content' => $stream['content'],
                'role' => $i === ($main ?? 0) ? 'mainAudio' : null,
                'sources' => [$type => $sources],
            ];
        }
        return $list;
    }

    /**
     * Address of the sound, for listening only.
     *
     * @param array $episode
     * @return array|null With url, type and size, null if there is nothing
     */
    public static function audio(array $episode): ?array {
        if ($episode['audio']) {
            return $episode['audio'][0];
        }
        foreach ($episode['streams'] as $stream) {
            if ($stream['audio'] && $stream['mp4']) {
                // The smallest picture costs the least data. The list is sorted.
                return ['url' => $stream['mp4'][0]['url'], 'type' => $stream['mp4'][0]['type'], 'size' => 0];
            }
        }
        return null;
    }

    /**
     * Languages of the captions, with translations that a teacher has released.
     *
     * @param activity $activity
     * @param \stdClass $event
     * @return string[] Names by code
     */
    public static function languages(activity $activity, \stdClass $event): array {
        if ($event->status !== library::READY) {
            // Opencast shows the recording to nobody, so its words stay here too.
            return [];
        }
        $list = [];
        foreach (index::languages($event->oceventid) as $code) {
            $list[$code] = index::language_name($code);
        }
        foreach (enrichment::translations($activity->id, $event->oceventid) as $code) {
            $list[$code] ??= get_string('translatedlanguage', 'mod_opencastvideo', index::language_name($code));
        }
        return $list;
    }

    /**
     * Captions in one of the languages.
     *
     * @param activity $activity
     * @param \stdClass $event
     * @param string $lang
     * @return array[] With start and end in milliseconds, and text
     */
    public static function cues(activity $activity, \stdClass $event, string $lang): array {
        if ($event->status !== library::READY) {
            return [];
        }
        return index::cues($event->oceventid, $lang) ?: enrichment::translated_cues($activity->id, $event->oceventid, $lang);
    }
}
