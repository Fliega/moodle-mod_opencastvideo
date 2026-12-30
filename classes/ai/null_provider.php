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
 * No service. This is the default.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class null_provider implements provider_interface {
    #[\Override]
    public function is_enabled(): bool {
        return false;
    }

    #[\Override]
    public function get_name(): string {
        return '';
    }

    #[\Override]
    public function generate_summary(array $cues, string $language): string {
        throw new \moodle_exception('error_off', 'mod_opencastvideo');
    }

    #[\Override]
    public function generate_flashcards(array $cues, string $language, int $count = 10): string {
        throw new \moodle_exception('error_off', 'mod_opencastvideo');
    }

    #[\Override]
    public function translate_cues(array $cues, string $language): array {
        throw new \moodle_exception('error_off', 'mod_opencastvideo');
    }
}
