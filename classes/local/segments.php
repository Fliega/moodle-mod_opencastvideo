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

/**
 * Which parts of a video were watched, and how often.
 *
 * A video is cut into pieces of ten seconds. One character for each piece holds how often it was watched, from 0 to 9
 * and then from a to z. Two hours need 720 characters in one row, whatever a person does.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class segments {
    /** Seconds of one piece. */
    public const LENGTH = 10;
    /** Longest video, in seconds. */
    public const MAX_DURATION = 86400;
    /** Highest count that is kept. */
    private const MAX_COUNT = 35;

    /** @var int[] Counts by the number of the piece */
    private array $counts;

    /**
     * Counts from a stored text.
     *
     * @param string $stored
     * @param int $duration Seconds
     */
    public function __construct(string $stored, int $duration) {
        $size = self::size($duration);
        $this->counts = [];
        for ($i = 0; $i < $size; $i++) {
            $char = $stored[$i] ?? '0';
            $this->counts[] = ctype_alnum($char) ? (int) base_convert($char, 36, 10) : 0;
        }
    }

    /**
     * Number of pieces of a video.
     *
     * @param int $duration Seconds
     * @return int
     */
    public static function size(int $duration): int {
        return (int) ceil(max(0, min(self::MAX_DURATION, $duration)) / self::LENGTH);
    }

    /**
     * Counts pieces that were watched now.
     *
     * @param int[] $pieces Numbers of the pieces
     */
    public function add(array $pieces): void {
        foreach ($pieces as $piece) {
            if (isset($this->counts[$piece])) {
                $this->counts[$piece] = min(self::MAX_COUNT, $this->counts[$piece] + 1);
            }
        }
    }

    /**
     * Counts of all pieces.
     *
     * @return int[]
     */
    public function counts(): array {
        return $this->counts;
    }

    /**
     * Share of the video that was watched at least once.
     *
     * @return int Percent. 100 only if nothing is missing.
     */
    public function percent(): int {
        if (!$this->counts) {
            return 0;
        }
        return (int) floor(100 * count(array_filter($this->counts)) / count($this->counts));
    }

    /**
     * Text for the database.
     *
     * @return string
     */
    public function __toString(): string {
        return implode('', array_map(static fn(int $count): string => base_convert((string) $count, 10, 36), $this->counts));
    }
}
