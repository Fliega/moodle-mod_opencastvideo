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

use mod_opencastvideo\opencast\api_client;

/**
 * Series and videos a teacher can choose from in the form of the activity.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sources {
    /** Most results. */
    private const LIMIT = 25;
    /** @var access */
    private readonly access $access;

    /**
     * Choice for one person in one course.
     *
     * @param int $courseid
     * @param int $userid
     */
    public function __construct(int $courseid, int $userid) {
        $this->access = new access($courseid, $userid);
    }

    /**
     * Series.
     *
     * @param string $query
     * @return array[] With value, label and note
     */
    public function series(string $query): array {
        $list = [];
        foreach ($this->access->own_series() as $id => $title) {
            if ($query === '' || str_contains(\core_text::strtolower($title), \core_text::strtolower($query))) {
                $list[$id] = [
                    'value' => (string) $id,
                    'label' => $title,
                    'note' => get_string('usedincourse', 'mod_opencastvideo'),
                ];
            }
        }
        if (count($list) < self::LIMIT && ($query !== '' || $this->access->is_unlimited())) {
            foreach (\core\di::get(api_client::class)->search_series($query, self::LIMIT) as $series) {
                $id = (string) $series['identifier'];
                if (!isset($list[$id]) && $this->access->can_use_series($id)) {
                    $note = implode(', ', (array) ($series['organizers'] ?? []));
                    $list[$id] = ['value' => $id, 'label' => (string) $series['title'], 'note' => $note];
                }
            }
        }
        return array_slice(array_values($list), 0, self::LIMIT);
    }

    /**
     * Videos.
     *
     * @param string $query
     * @return array[] With value, label and note
     */
    public function events(string $query): array {
        $client = \core\di::get(api_client::class);
        $found = $query === '' && !$this->access->is_unlimited() ? [] : $client->search_events($query, self::LIMIT * 2);
        if ($query === '') {
            // Without a search the videos of the own series are the best proposal.
            foreach (array_slice(array_keys($this->access->own_series()), 0, 3) as $seriesid) {
                $found = array_merge($client->get_series_events((string) $seriesid, self::LIMIT), $found);
            }
        }
        $list = [];
        $allowed = [];
        foreach ($found as $event) {
            $id = (string) $event['identifier'];
            $seriesid = (string) ($event['is_part_of'] ?? '');
            $allowed[$seriesid] ??= $this->access->can_use_series($seriesid);
            if (isset($list[$id]) || (!$allowed[$seriesid] && !$this->access->can_use_event($id))) {
                continue;
            }
            $start = strtotime((string) ($event['start'] ?? ''));
            $note = [
                implode(', ', (array) ($event['presenter'] ?? [])),
                $start ? userdate($start, get_string('strftimedate', 'core_langconfig')) : '',
            ];
            $list[$id] = [
                'value' => $id,
                'label' => (string) $event['title'],
                'note' => implode(' · ', array_filter($note, 'strlen')),
            ];
        }
        return array_slice(array_values($list), 0, self::LIMIT);
    }
}
