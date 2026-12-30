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

namespace mod_opencastvideo\ai;

/**
 * Service that writes learning material from the captions of a video.
 *
 * Everything in the activity works without one.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface provider_interface {
    /**
     * Whether the service is set up.
     *
     * @return bool
     */
    public function is_enabled(): bool;

    /**
     * Name for people, shown beside each text.
     *
     * @return string
     */
    public function get_name(): string;

    /**
     * Summary and key points.
     *
     * @param array[] $cues With start and end in milliseconds, and text
     * @param string $language Name of the language to write in
     * @return string Text, then one line for each point: "- [12:34] Point"
     */
    public function generate_summary(array $cues, string $language): string;

    /**
     * Cards with a question and an answer.
     *
     * @param array[] $cues
     * @param string $language
     * @param int $count
     * @return string Pairs of lines: "Q: ..." and "A: ..."
     */
    public function generate_flashcards(array $cues, string $language, int $count = 10): string;

    /**
     * Captions in another language.
     *
     * @param array[] $cues
     * @param string $language
     * @return array[] The same cues with other texts
     */
    public function translate_cues(array $cues, string $language): array;
}
