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
 * Uses the AI subsystem of Moodle with the providers, limits and logs of the site.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class core_provider extends prompting_provider {
    /**
     * Provider for one request.
     *
     * @param int $contextid
     * @param int $userid Person who asks for the text
     */
    public function __construct(
        /** @var int */
        private readonly int $contextid,
        /** @var int */
        private readonly int $userid
    ) {
    }

    #[\Override]
    public function is_enabled(): bool {
        $action = \core_ai\aiactions\generate_text::class;
        return !empty(\core\di::get(\core_ai\manager::class)->get_providers_for_actions([$action], true)[$action]);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('ai_core', 'mod_opencastvideo');
    }

    #[\Override]
    protected function complete(string $task, string $material): string {
        $action = new \core_ai\aiactions\generate_text($this->contextid, $this->userid, "$task\n\n---\n$material");
        $response = \core\di::get(\core_ai\manager::class)->process_action($action);
        if (!$response->get_success()) {
            $reason = $response->get_errorcode() . ' ' . $response->get_errormessage();
            throw new \moodle_exception('error_ai', 'mod_opencastvideo', '', null, $reason);
        }
        return (string) ($response->get_response_data()['generatedcontent'] ?? '');
    }
}
