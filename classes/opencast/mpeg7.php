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
 * Reads the texts Opencast found on slides (MPEG-7 catalog of the text recognition).
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mpeg7 {
    /** Most segments that are read from one file. */
    private const MAX_SEGMENTS = 2000;
    /** Longest text of one slide. */
    private const MAX_TEXT = 8000;

    /**
     * Segments of a video.
     *
     * @param string $xml
     * @return array[] With start and end in milliseconds, and text
     */
    public static function parse(string $xml): array {
        // Entities are never needed in these files, and they could make a small file huge.
        if ($xml === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return [];
        }
        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$document) {
            return [];
        }
        $segments = [];
        foreach ($document->xpath('//*[local-name()="VideoSegment"]') ?: [] as $segment) {
            if (count($segments) >= self::MAX_SEGMENTS) {
                break;
            }
            $start = self::first($segment, './*[local-name()="MediaTime"]/*[local-name()="MediaRelTimePoint"]');
            $length = self::first($segment, './*[local-name()="MediaTime"]/*[local-name()="MediaDuration"]');
            $from = self::milliseconds($start);
            $segments[] = [
                'start' => $from,
                'end' => $from + self::milliseconds($length),
                'text' => self::text($segment),
            ];
        }
        return $segments;
    }

    /**
     * All words of a segment, from top to bottom and from left to right.
     *
     * @param \SimpleXMLElement $segment
     * @return string
     */
    private static function text(\SimpleXMLElement $segment): string {
        $words = [];
        foreach ($segment->xpath('.//*[local-name()="VideoText"]/*[local-name()="Text"]') ?: [] as $text) {
            $words[] = trim((string) $text);
        }
        if (!$words) {
            foreach ($segment->xpath('.//*[local-name()="FreeTextAnnotation"]') ?: [] as $text) {
                $words[] = trim((string) $text);
            }
        }
        $text = preg_replace('/\s+/u', ' ', fix_utf8(implode(' ', array_filter($words, 'strlen'))));
        return \core_text::substr(trim($text), 0, self::MAX_TEXT);
    }

    /**
     * Text of the first element that matches.
     *
     * @param \SimpleXMLElement $element
     * @param string $path
     * @return string
     */
    private static function first(\SimpleXMLElement $element, string $path): string {
        $found = $element->xpath($path);
        return $found ? trim((string) $found[0]) : '';
    }

    /**
     * Time or duration in milliseconds, such as "T00:01:40:0F1000" or "PT1M40S15N25F".
     *
     * @param string $time
     * @return int
     */
    public static function milliseconds(string $time): int {
        if (preg_match('/^T(\d+):(\d+):(\d+)(?::(\d+)F(\d+))?/', $time, $m)) {
            $fraction = !empty($m[5]) ? (int) round(1000 * (int) $m[4] / (int) $m[5]) : 0;
            return ((int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3]) * 1000 + $fraction;
        }
        if (preg_match('/^P(?:(\d+)D)?T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?(?:(\d+)N)?(?:(\d+)F)?$/', $time, $m)) {
            $m += array_fill(0, 7, '');
            $fraction = (int) $m[6] ? (int) round(1000 * (int) $m[5] / (int) $m[6]) : 0;
            return ((int) $m[1] * 86400 + (int) $m[2] * 3600 + (int) $m[3] * 60 + (int) $m[4]) * 1000 + $fraction;
        }
        return 0;
    }
}
