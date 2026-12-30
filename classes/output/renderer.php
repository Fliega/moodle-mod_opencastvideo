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

namespace mod_opencastvideo\output;

/**
 * Renderer of the activity.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends \plugin_renderer_base {
    /**
     * Course hub.
     *
     * @param hub $hub
     * @return string
     */
    protected function render_hub(hub $hub): string {
        return $this->render_from_template('mod_opencastvideo/hub', $hub->export_for_template($this));
    }

    /**
     * Page with the player.
     *
     * @param watch $watch
     * @return string
     */
    protected function render_watch(watch $watch): string {
        return $this->render_from_template('mod_opencastvideo/watch', $watch->export_for_template($this));
    }

    /**
     * Page for teachers.
     *
     * @param studio $studio
     * @return string
     */
    protected function render_studio(studio $studio): string {
        return $this->render_from_template('mod_opencastvideo/studio', $studio->export_for_template($this));
    }

    /**
     * Figures.
     *
     * @param report $report
     * @return string
     */
    protected function render_report(report $report): string {
        return $this->render_from_template('mod_opencastvideo/report', $report->export_for_template($this));
    }
}
