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

/**
 * Reads and writes WebVTT captions.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vtt {
    /** Most cues that are read from one file. A lecture of two hours has about 2500. */
    public const MAX_CUES = 20000;
    /** Longest text of one cue. */
    private const MAX_TEXT = 2000;

    /**
     * Cues of a file.
     *
     * @param string $text
     * @return array[] With start and end in milliseconds, and text
     */
    public static function parse(string $text): array {
        $text = str_replace(["\r\n", "\r"], "\n", fix_utf8(preg_replace('/^\xEF\xBB\xBF/', '', $text)));
        $cues = [];
        $time = '((?:\d{1,3}:)?\d{1,2}:\d{2}[.,]\d{3})';
        foreach (explode("\n\n", preg_replace('/\n{3,}/', "\n\n", $text)) as $block) {
            $lines = explode("\n", trim($block, "\n"));
            $row = isset($lines[0]) && str_contains($lines[0], '-->') ? 0 : 1;
            if (!isset($lines[$row]) || !preg_match("/^\s*$time\s+-->\s+$time/", $lines[$row], $found)) {
                continue;
            }
            $content = self::plain(implode(' ', array_slice($lines, $row + 1)));
            $start = self::milliseconds($found[1]);
            $end = self::milliseconds($found[2]);
            if ($content !== '' && $end > $start) {
                $cues[] = ['start' => $start, 'end' => $end, 'text' => $content];
            }
            if (count($cues) >= self::MAX_CUES) {
                break;
            }
        }
        usort($cues, static fn(array $a, array $b): int => $a['start'] <=> $b['start']);
        return $cues;
    }

    /**
     * Text of a cue without marks for voices and styles.
     *
     * @param string $text
     * @return string
     */
    private static function plain(string $text): string {
        // Only real tags are removed, so that a text such as "p<0.05" stays complete.
        $text = preg_replace('/<\/?(?:[bicuv]|ruby|rt|lang)(?:[.\s][^<>]*)?>|<\d[\d:.]*>/i', '', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return \core_text::substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, self::MAX_TEXT);
    }

    /**
     * Time of a cue in milliseconds.
     *
     * @param string $time
     * @return int
     */
    private static function milliseconds(string $time): int {
        [$clock, $rest] = explode('.', str_replace(',', '.', $time));
        $seconds = 0;
        foreach (explode(':', $clock) as $part) {
            $seconds = $seconds * 60 + (int) $part;
        }
        return $seconds * 1000 + (int) $rest;
    }

    /**
     * File with the given cues.
     *
     * @param iterable $cues With start and end in milliseconds, and text
     * @return string
     */
    public static function build(iterable $cues): string {
        $blocks = ['WEBVTT'];
        foreach ($cues as $cue) {
            $text = str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $cue['text']);
            $blocks[] = self::clock($cue['start']) . ' --> ' . self::clock($cue['end']) . "\n" . $text;
        }
        return implode("\n\n", $blocks) . "\n";
    }

    /**
     * Milliseconds as time of a cue.
     *
     * @param int $time
     * @return string
     */
    private static function clock(int $time): string {
        $seconds = intdiv($time, 1000);
        return sprintf('%02d:%02d:%02d.%03d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60, $time % 1000);
    }
}
