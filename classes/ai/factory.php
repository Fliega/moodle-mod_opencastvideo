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
 * Gives the service that the administrator has chosen.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class factory {
    /**
     * Service for one person in one context.
     *
     * @param int $contextid
     * @param int $userid
     * @return provider_interface
     */
    public function get(int $contextid, int $userid): provider_interface {
        $provider = match ((string) get_config('mod_opencastvideo', 'aiprovider')) {
            'core' => new core_provider($contextid, $userid),
            'openai' => new openai_provider(),
            default => new null_provider(),
        };
        return $provider->is_enabled() ? $provider : new null_provider();
    }

    /**
     * Whether a person still has to accept the rules of the site for AI.
     *
     * @param int $userid
     * @return bool
     */
    public function needs_policy(int $userid): bool {
        return get_config('mod_opencastvideo', 'aiprovider') === 'core' && !\core_ai\manager::get_user_policy_status($userid);
    }
}
