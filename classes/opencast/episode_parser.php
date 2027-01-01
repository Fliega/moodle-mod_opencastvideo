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

namespace mod_opencastvideo\opencast;

use mod_opencastvideo\local\library;

/**
 * Turns the answer of Opencast about one video into the parts that the player and the search need.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class episode_parser {
    /** Channels that are never shown, because they hold drafts. */
    private const DRAFTS = ['internal', 'engage-live'];

    /**
     * Reads an event.
     *
     * @param array $event Answer of the External API with publications
     * @param string[] $channels Channels to look at first
     * @return array
     */
    public static function parse(array $event, array $channels = []): array {
        $publication = self::choose($event['publications'] ?? [], $channels);
        $media = $publication['media'] ?? [];
        $attachments = $publication['attachments'] ?? [];
        $streams = self::streams($media);
        $episode = [
            'id' => (string) ($event['identifier'] ?? ''),
            'title' => self::text($event['title'] ?? '', 255),
            'presenter' => self::text(implode(', ', (array) ($event['presenter'] ?? [])), 255),
            'description' => self::text($event['description'] ?? '', 5000),
            'seriesid' => (string) ($event['is_part_of'] ?? ''),
            'series' => self::text($event['series'] ?? '', 255),
            'start' => (int) strtotime((string) ($event['start'] ?? $event['created'] ?? '')),
            'streams' => $streams,
            'audio' => self::audio($media),
            'captions' => self::captions(array_merge($media, $attachments, $publication['metadata'] ?? [])),
            'slides' => self::slides($attachments),
            'texts' => self::find($publication['metadata'] ?? [], 'mpeg-7/text'),
            'preview' => self::preview($attachments),
        ];
        $episode['duration'] = self::duration($event, $media);
        $episode['status'] = self::status($event, $streams || $episode['audio']);
        $files = array_column($episode['captions'], 'url');
        $files[] = $episode['texts'];
        $files = array_merge($files, array_column($episode['slides'], 'url'));
        // Signed addresses change with every request, so only the part before the question mark counts.
        $episode['hash'] = hash('sha256', implode("\n", array_map([self::class, 'bare'], $files)));
        return $episode;
    }

    /**
     * Address without its query.
     *
     * @param string $url
     * @return string
     */
    private static function bare(string $url): string {
        return explode('?', $url, 2)[0];
    }

    /**
     * Publication to be shown.
     *
     * @param array[] $publications
     * @param string[] $channels
     * @return array Empty if nothing is published
     */
    private static function choose(array $publications, array $channels): array {
        $found = [];
        foreach ($publications as $publication) {
            $channel = (string) ($publication['channel'] ?? '');
            if (!in_array($channel, self::DRAFTS, true) && !empty($publication['media'])) {
                $found[$channel] ??= $publication;
            }
        }
        foreach ($channels as $channel) {
            if (isset($found[$channel])) {
                return $found[$channel];
            }
        }
        return $found ? reset($found) : [];
    }

    /**
     * Video streams, the camera first.
     *
     * @param array[] $media
     * @return array[] With content, audio, mp4 and hls
     */
    private static function streams(array $media): array {
        $streams = [];
        foreach ($media as $track) {
            $url = self::url($track);
            $type = strtolower((string) ($track['mediatype'] ?? ''));
            $playlist = str_contains($type, 'mpegurl') || str_ends_with(self::bare($url), '.m3u8');
            if ($url === '' || !empty($track['is_live']) || (!$playlist && !str_starts_with($type, 'video/'))) {
                continue;
            }
            if ($playlist && isset($track['is_master_playlist']) && !$track['is_master_playlist']) {
                continue;
            }
            $content = clean_param(explode('/', (string) ($track['flavor'] ?? ''))[0], PARAM_ALPHANUMEXT) ?: 'presenter';
            $streams[$content] ??= ['content' => $content, 'audio' => false, 'mp4' => [], 'hls' => []];
            $streams[$content]['audio'] = $streams[$content]['audio'] || !empty($track['has_audio']);
            $streams[$content][$playlist ? 'hls' : 'mp4'][] = [
                'url' => $url,
                'type' => $playlist ? 'application/x-mpegURL' : $type,
                'width' => (int) ($track['width'] ?? 0),
                'height' => (int) ($track['height'] ?? 0),
            ];
        }
        foreach ($streams as &$stream) {
            usort($stream['mp4'], static fn(array $a, array $b): int => $a['height'] <=> $b['height']);
        }
        unset($stream);
        $order = ['presenter' => 0, 'presentation' => 1];
        uasort($streams, static fn(array $a, array $b): int => ($order[$a['content']] ?? 2) <=> ($order[$b['content']] ?? 2));
        return array_values($streams);
    }

    /**
     * Audio files for listening.
     *
     * @param array[] $media
     * @return array[] With url, type and size
     */
    private static function audio(array $media): array {
        $list = [];
        foreach ($media as $track) {
            $type = strtolower((string) ($track['mediatype'] ?? ''));
            if (str_starts_with($type, 'audio/') && !str_contains($type, 'mpegurl') && self::url($track) !== '') {
                $list[] = ['url' => self::url($track), 'type' => $type, 'size' => max(0, (int) ($track['size'] ?? 0))];
            }
        }
        return $list;
    }

    /**
     * Captions, one file for each language.
     *
     * @param array[] $elements
     * @return array[] With url and lang
     */
    private static function captions(array $elements): array {
        $list = [];
        foreach ($elements as $element) {
            $flavor = (string) ($element['flavor'] ?? '');
            $url = self::url($element);
            $isvtt = ($element['mediatype'] ?? '') === 'text/vtt' || str_ends_with(self::bare($url), '.vtt');
            if ($url === '' || !$isvtt || !str_starts_with($flavor, 'captions/')) {
                continue;
            }
            // Older versions keep the language in the flavor, newer ones in a tag.
            $lang = preg_match('/\+([a-z]{2,3}(?:[-_][a-z0-9]+)*)$/i', $flavor, $found) ? $found[1] : '';
            foreach ((array) ($element['tags'] ?? []) as $tag) {
                $lang = str_starts_with((string) $tag, 'lang:') ? substr((string) $tag, 5) : $lang;
            }
            $lang = \core_text::substr(strtolower(clean_param($lang, PARAM_ALPHANUMEXT)), 0, 20);
            $list[$lang] ??= ['url' => $url, 'lang' => $lang];
        }
        return array_values($list);
    }

    /**
     * Images of the slides.
     *
     * @param array[] $attachments
     * @return array[] With start in milliseconds, and url
     */
    private static function slides(array $attachments): array {
        $slides = [];
        foreach ($attachments as $attachment) {
            if (!str_ends_with((string) ($attachment['flavor'] ?? ''), '/segment+preview') || self::url($attachment) === '') {
                continue;
            }
            if (preg_match('/time=(T[\d:F]+)/', (string) ($attachment['ref'] ?? ''), $found)) {
                $start = mpeg7::milliseconds($found[1]);
                $slides[$start] = ['start' => $start, 'url' => self::url($attachment)];
            }
        }
        ksort($slides);
        return array_values($slides);
    }

    /**
     * Image for lists and for the start of the player. Slides say more about a lecture than a face.
     *
     * @param array[] $attachments
     * @return string
     */
    private static function preview(array $attachments): string {
        foreach (['presentation/player+preview', 'presenter/player+preview'] as $flavor) {
            $url = self::find($attachments, $flavor);
            if ($url !== '') {
                return $url;
            }
        }
        foreach ($attachments as $attachment) {
            if (preg_match('/\/(player|search)\+preview$/', (string) ($attachment['flavor'] ?? ''))) {
                return self::url($attachment);
            }
        }
        return '';
    }

    /**
     * Address of the first element with a flavor.
     *
     * @param array[] $elements
     * @param string $flavor
     * @return string
     */
    private static function find(array $elements, string $flavor): string {
        foreach ($elements as $element) {
            if (($element['flavor'] ?? '') === $flavor) {
                return self::url($element);
            }
        }
        return '';
    }

    /**
     * Address of an element, if it is one for the web.
     *
     * @param array $element
     * @return string
     */
    private static function url(array $element): string {
        $url = (string) ($element['url'] ?? '');
        return preg_match('/^https?:\/\//i', $url) ? $url : '';
    }

    /**
     * Length in seconds.
     *
     * @param array $event
     * @param array[] $media
     * @return int
     */
    private static function duration(array $event, array $media): int {
        // The files are more exact than the event, which keeps its planned length after cutting.
        $longest = max([0, ...array_map(static fn(array $track): int => (int) ($track['duration'] ?? 0), $media)]);
        return intdiv($longest ?: (int) ($event['duration'] ?? 0), 1000);
    }

    /**
     * State of the video.
     *
     * @param array $event
     * @param bool $playable
     * @return string
     */
    private static function status(array $event, bool $playable): string {
        if ($playable) {
            return library::READY;
        }
        return match (strtoupper((string) ($event['processing_state'] ?? ''))) {
            'FAILED', 'FAILING', 'STOPPED' => library::FAILED,
            'SUCCEEDED' => library::UNPUBLISHED,
            default => library::PROCESSING,
        };
    }

    /**
     * Plain text of a limited length.
     *
     * @param mixed $value
     * @param int $length
     * @return string
     */
    private static function text($value, int $length): string {
        // Control characters are not allowed in XML, so one of them would break the podcast.
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', fix_utf8((string) $value));
        return \core_text::substr(trim($text), 0, $length);
    }
}
