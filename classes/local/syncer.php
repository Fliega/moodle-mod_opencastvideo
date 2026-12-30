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
use mod_opencastvideo\opencast\api_exception;

/**
 * Keeps titles, states and texts up to date in the background.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class syncer {
    /** Videos that are read in one run. */
    private const MAX_EVENTS = 50;
    /** Seconds until something is asked for again. */
    private const AGE = HOURSECS;

    /**
     * One run of the scheduled task.
     */
    public static function run(): void {
        global $DB;
        if (!\core\di::get(api_client::class)->is_configured()) {
            mtrace('Opencast is not set up.');
            return;
        }
        try {
            \core\di::get(api_client::class)->get_account();
        } catch (api_exception $e) {
            // Without a connection every single request would wait until its time is over.
            mtrace($e->getMessage() . ' ' . $e->debuginfo);
            return;
        }
        uploads::check_processing();
        $now = \core\di::get(\core\clock::class)->time();
        $old = $now - self::AGE;
        foreach (self::series($old) as $seriesid) {
            library::freshen_series($seriesid);
        }
        foreach (self::unknown() as $eventid) {
            library::refresh_event($eventid);
        }
        $events = $DB->get_records_sql(
            'SELECT e.*
               FROM {opencastvideo_events} e
              WHERE (e.status = :processing OR (e.status <> :missing AND e.timechecked < :old))
                AND EXISTS (SELECT 1 FROM {opencastvideo} o WHERE o.oceventid = e.oceventid AND o.retentionstate = 0)
           ORDER BY e.timechecked, e.id',
            ['processing' => library::PROCESSING, 'missing' => library::MISSING, 'old' => $old],
            0,
            self::MAX_EVENTS
        );
        foreach ($events as $event) {
            library::refresh_event($event->oceventid);
        }
        $waiting = ['status' => library::READY, 'timeindexed' => 0];
        foreach ($DB->get_records('opencastvideo_events', $waiting, 'timemodified DESC, id', '*', 0, self::MAX_EVENTS) as $event) {
            index::ensure($event);
        }
    }

    /**
     * Videos that Moodle knows nothing about, because Opencast did not answer when the activity was saved or restored.
     *
     * @return string[]
     */
    private static function unknown(): array {
        global $DB;
        $rows = $DB->get_records_sql(
            'SELECT o.oceventid
               FROM {opencastvideo} o
              WHERE o.oceventid IS NOT NULL AND o.retentionstate = 0
                AND NOT EXISTS (SELECT 1 FROM {opencastvideo_events} e WHERE e.oceventid = o.oceventid)
           GROUP BY o.oceventid
           ORDER BY MAX(o.id) DESC',
            [],
            0,
            self::MAX_EVENTS
        );
        return array_column($rows, 'oceventid');
    }

    /**
     * Series of visible activities whose videos were not checked for a while.
     *
     * @param int $old
     * @return string[]
     */
    private static function series(int $old): array {
        global $DB;
        return $DB->get_fieldset_sql(
            'SELECT DISTINCT o.ocseriesid
               FROM {opencastvideo} o
              WHERE o.ocseriesid IS NOT NULL AND o.retentionstate = 0
                AND NOT EXISTS (
                    SELECT 1 FROM {opencastvideo_events} e WHERE e.ocseriesid = o.ocseriesid AND e.timechecked >= ?
                )',
            [$old]
        );
    }

    /**
     * Writes a fault of Opencast into the log of the task. A page goes on with what Moodle knows and stays quiet: with
     * developer debugging, a message of a page would stop it, and the connection check shows the cause.
     *
     * @param \moodle_exception $e
     */
    public static function note(\moodle_exception $e): void {
        if (CLI_SCRIPT && !PHPUNIT_TEST) {
            mtrace('Opencast: ' . $e->getMessage() . ' ' . $e->debuginfo);
        }
    }
}
