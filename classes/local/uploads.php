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
 * Recordings on their way from the browser through Moodle to Opencast.
 *
 * The browser sends pieces of a few megabytes, so no limit of PHP has to be raised and a broken connection costs one
 * piece only. A background task sends the finished files to Opencast.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class uploads {
    /** Pieces are arriving. */
    public const RECEIVING = 'receiving';
    /** Waits for the background task. */
    public const QUEUED = 'queued';
    /** Opencast is working on it. */
    public const PROCESSING = 'processing';
    /** Can be watched. */
    public const DONE = 'done';
    /** Given up. */
    public const FAILED = 'failed';

    /** Camera. */
    public const CAMERA = 'presenter';
    /** Slides or screen. */
    public const SLIDES = 'presentation';
    /** Endings of files that are taken. */
    public const EXTENSIONS = ['mp4', 'm4v', 'mov', 'webm', 'mkv', 'avi', 'mpg', 'mpeg', 'mp3', 'm4a', 'wav'];
    /** Most clips of one recording. */
    public const MAX_CLIPS = 20;
    /** Most uploads of one person that have not arrived completely. */
    private const MAX_OPEN = 5;
    /** Attempts to send a recording to Opencast. Moodle waits twice as long after each, so this lasts for two hours. */
    private const MAX_ATTEMPTS = 8;

    /**
     * Largest recording, in bytes.
     *
     * @return int
     */
    public static function max_size(): int {
        return max(1, (int) (get_config('mod_opencastvideo', 'maxuploadsize') ?: 4)) * 1073741824;
    }

    /**
     * Size of one piece, in bytes.
     *
     * @return int
     */
    public static function chunk_size(): int {
        $limit = (int) get_real_size(ini_get('post_max_size'));
        return $limit > 0 ? max(262144, min(8388608, (int) ($limit * 0.9))) : 8388608;
    }

    /**
     * Whether clips of the same kind can be joined.
     *
     * @return bool
     */
    public static function can_join(): bool {
        return trim((string) get_config('mod_opencastvideo', 'joinworkflow')) !== '';
    }

    /**
     * Starts an upload. One person can have only a few on this server at the same time.
     *
     * @param activity $activity
     * @param int $userid
     * @param array $data title, presenter, seriesid, workflow and clips
     * @return \stdClass
     */
    public static function start(activity $activity, int $userid, array $data): \stdClass {
        $course = \core\context\course::instance($activity->courseid);
        require_capability('mod/opencastvideo:upload', $course, $userid);
        $activity->require('manage', $userid);
        $row = self::row($activity, $userid, $data);
        $lock = \core\lock\lock_config::get_lock_factory('mod_opencastvideo')->get_lock("uploads_$userid", 10);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'mod_opencastvideo');
        }
        try {
            return self::add($row);
        } finally {
            $lock->release();
        }
    }

    /**
     * Adds an upload, unless the person has too many files here already.
     *
     * @param array $row
     * @return \stdClass
     */
    private static function add(array $row): \stdClass {
        global $DB;
        // Files stay here until Opencast has them, for a long time if it is down.
        $open = 'userid = ? AND status IN (?, ?)';
        $params = [$row['userid'], self::RECEIVING, self::QUEUED];
        if ($DB->count_records_select('opencastvideo_uploads', $open, $params) >= self::MAX_OPEN) {
            throw new \moodle_exception('error_openuploads', 'mod_opencastvideo');
        }
        $id = $DB->insert_record('opencastvideo_uploads', $row);
        return $DB->get_record('opencastvideo_uploads', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Checks what somebody wants to upload.
     *
     * @param activity $activity
     * @param int $userid
     * @param array $data title, presenter, seriesid, workflow and clips
     * @return array Fields of the row
     */
    private static function row(activity $activity, int $userid, array $data): array {
        $title = notes::clean($data['title'], 255);
        if ($title === '') {
            throw new \moodle_exception('error_emptytext', 'mod_opencastvideo');
        }
        $seriesid = (string) $data['seriesid'];
        if ($activity->record->displaymode === activity::MODE_SERIES && $activity->record->ocseriesid) {
            $seriesid = $activity->record->ocseriesid;
        }
        if ($seriesid !== '' && !(new access($activity->courseid, $userid))->can_upload_to_series($seriesid)) {
            throw new \moodle_exception('error_noaccess', 'mod_opencastvideo');
        }
        $workflow = self::workflow((string) $data['workflow']);
        $clips = self::clips($data['clips']);
        $now = \core\di::get(\core\clock::class)->time();
        return [
            'opencastvideoid' => $activity->id,
            'course' => $activity->courseid,
            'userid' => $userid,
            'title' => $title,
            'presenter' => notes::clean($data['presenter'], 255),
            'ocseriesid' => $seriesid ?: null,
            'workflow' => $workflow,
            'clips' => json_encode($clips, JSON_UNESCAPED_UNICODE),
            'status' => self::RECEIVING,
            'replaces' => $activity->record->oceventid ?: null,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
    }

    /**
     * Workflows a teacher may choose from.
     *
     * @return string[] Titles by id, the default first
     */
    public static function workflows(): array {
        $default = trim((string) get_config('mod_opencastvideo', 'workflow')) ?: 'schedule-and-upload';
        $allowed = array_filter(array_map('trim', explode(',', (string) get_config('mod_opencastvideo', 'workflows'))), 'strlen');
        $allowed = array_unique([$default, ...$allowed]);
        if (count($allowed) === 1) {
            return [$default => $default];
        }
        try {
            $titles = \core\di::get(api_client::class)->get_workflows();
        } catch (api_exception) {
            $titles = [];
        }
        return array_combine($allowed, array_map(static fn(string $id): string => $titles[$id] ?? $id, $allowed));
    }

    /**
     * Workflow of an upload.
     *
     * @param string $wanted
     * @return string
     */
    private static function workflow(string $wanted): string {
        $list = self::workflows();
        return isset($list[$wanted]) ? $wanted : (string) array_key_first($list);
    }

    /**
     * Clips with checked names, kinds and sizes.
     *
     * @param array[] $clips
     * @return array[]
     */
    private static function clips(array $clips): array {
        if (!$clips || count($clips) > self::MAX_CLIPS) {
            throw new \moodle_exception('error_clips', 'mod_opencastvideo', '', self::MAX_CLIPS);
        }
        $list = [];
        $kinds = [];
        foreach ($clips as $clip) {
            $name = clean_param($clip['name'], PARAM_FILE);
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($extension, self::EXTENSIONS, true) || $clip['size'] < 1) {
                throw new \moodle_exception('error_filetype', 'mod_opencastvideo', '', implode(', ', self::EXTENSIONS));
            }
            $kind = $clip['kind'] === self::SLIDES ? self::SLIDES : self::CAMERA;
            $kinds[$kind] = ($kinds[$kind] ?? 0) + 1;
            $list[] = [
                'name' => $name,
                'extension' => $extension,
                'size' => (int) $clip['size'],
                'kind' => $kind,
                'title' => notes::clean($clip['title'], 255),
                'duration' => max(0, min(segments::MAX_DURATION, (int) $clip['duration'])),
            ];
        }
        if (array_sum(array_column($list, 'size')) > self::max_size()) {
            throw new \moodle_exception('error_toolarge', 'mod_opencastvideo', '', display_size(self::max_size()));
        }
        if (max($kinds) > 1 && !self::can_join()) {
            throw new \moodle_exception('error_cannotjoin', 'mod_opencastvideo');
        }
        return $list;
    }

    /**
     * File of a clip on this server.
     *
     * @param \stdClass $upload
     * @param int $clip
     * @return string
     */
    private static function path(\stdClass $upload, int $clip): string {
        return make_upload_directory('mod_opencastvideo/' . (int) $upload->id) . '/clip' . $clip;
    }

    /**
     * Upload of a person.
     *
     * @param int $id
     * @param int $userid
     * @return \stdClass
     */
    public static function own(int $id, int $userid): \stdClass {
        global $DB;
        return $DB->get_record('opencastvideo_uploads', ['id' => $id, 'userid' => $userid], '*', MUST_EXIST);
    }

    /**
     * Adds a piece to a clip.
     *
     * @param \stdClass $upload
     * @param int $number Of the clip
     * @param int $offset Where the piece starts
     * @param resource $stream
     * @return int Bytes that have arrived. The browser goes on from there, also after a lost answer.
     */
    public static function write(\stdClass $upload, int $number, int $offset, $stream): int {
        $clip = json_decode($upload->clips, true)[$number] ?? null;
        if (!$clip || $upload->status !== self::RECEIVING) {
            throw new \invalid_parameter_exception('clip');
        }
        $file = fopen(self::path($upload, $number), 'c+b');
        if (!$file || !flock($file, LOCK_EX | LOCK_NB)) {
            throw new \moodle_exception('error_busy', 'mod_opencastvideo');
        }
        try {
            fseek($file, 0, SEEK_END);
            $size = ftell($file);
            if ($size === $offset && $size < $clip['size']) {
                $most = min(self::chunk_size(), $clip['size'] - $size);
                $written = stream_copy_to_stream($stream, $file, $most);
                if ($written === false || !fflush($file)) {
                    // Half a piece, on a full disk for example, must not stay.
                    ftruncate($file, $size);
                    throw new \moodle_exception('error_storage', 'mod_opencastvideo');
                }
                $size += $written;
            }
            return $size;
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }

    /**
     * Hands a complete upload to the background task.
     *
     * @param \stdClass $upload
     */
    public static function finish(\stdClass $upload): void {
        if ($upload->status !== self::RECEIVING) {
            return;
        }
        foreach (json_decode($upload->clips, true) as $number => $clip) {
            $path = self::path($upload, $number);
            clearstatcache(true, $path);
            if (!is_file($path) || filesize($path) !== $clip['size']) {
                throw new \moodle_exception('error_incomplete', 'mod_opencastvideo', '', $clip['name']);
            }
        }
        self::change($upload, ['status' => self::QUEUED]);
        $task = new \mod_opencastvideo\task\send_upload();
        $task->set_custom_data(['id' => (int) $upload->id]);
        $task->set_userid((int) $upload->userid);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Changes the row of an upload.
     *
     * @param \stdClass $upload
     * @param array $fields
     */
    private static function change(\stdClass $upload, array $fields): void {
        global $DB;
        $fields['timemodified'] = \core\di::get(\core\clock::class)->time();
        $DB->update_record('opencastvideo_uploads', ['id' => $upload->id] + $fields);
        foreach ($fields as $name => $value) {
            $upload->$name = $value;
        }
    }

    /**
     * Stops an upload or removes a failed one from the list.
     *
     * @param \stdClass $upload
     */
    public static function delete(\stdClass $upload): void {
        global $DB;
        if (!in_array($upload->status, [self::RECEIVING, self::FAILED, self::DONE], true)) {
            throw new \moodle_exception('error_busy', 'mod_opencastvideo');
        }
        self::delete_files((int) $upload->id);
        $DB->delete_records('opencastvideo_uploads', ['id' => $upload->id]);
    }

    /**
     * Deletes the files of an upload.
     *
     * @param int $id
     */
    private static function delete_files(int $id): void {
        global $CFG;
        remove_dir("$CFG->dataroot/mod_opencastvideo/$id");
    }

    /**
     * Sends an upload to Opencast. Called by the background task.
     *
     * @param int $id
     */
    public static function send(int $id): void {
        global $DB;
        $upload = $DB->get_record('opencastvideo_uploads', ['id' => $id]);
        if (!$upload || $upload->status !== self::QUEUED) {
            return;
        }
        if (!self::is_allowed($upload)) {
            self::fail($upload, get_string('error_noaccess', 'mod_opencastvideo'));
            return;
        }
        self::change($upload, ['attempts' => $upload->attempts + 1]);
        try {
            $eventid = self::ingest($upload);
        } catch (\Throwable $e) {
            if ((!$e instanceof api_exception || $e->is_temporary()) && $upload->attempts < self::MAX_ATTEMPTS) {
                throw $e;
            }
            mtrace($e->getMessage() . ' ' . ($e->debuginfo ?? ''));
            // The text of an error in the code is nothing for the person who waits for the video.
            $reason = $e instanceof \moodle_exception ? $e->getMessage() : get_string('error_storage', 'mod_opencastvideo');
            self::fail($upload, $reason);
            return;
        }
        self::change($upload, ['status' => self::PROCESSING, 'oceventid' => $eventid, 'error' => null]);
        self::delete_files($id);
        library::expect($eventid, (string) $upload->ocseriesid, $upload->title, (string) $upload->presenter);
        self::attach($upload, false);
    }

    /**
     * Whether the person may still upload and change the activity. Hours can lie between the upload and its end.
     *
     * @param \stdClass $upload
     * @return bool
     */
    private static function is_allowed(\stdClass $upload): bool {
        $userid = (int) $upload->userid;
        if (!$upload->opencastvideoid) {
            // The activity was deleted. The recording belongs to the course, so its way goes on.
            $context = \core\context\course::instance($upload->course, IGNORE_MISSING);
            return $context && has_capability('mod/opencastvideo:upload', $context, $userid)
                && can_access_course(get_course($upload->course), $userid, '', true);
        }
        $activity = activity::from_id((int) $upload->opencastvideoid);
        return $activity && $activity->is_open_to($userid) && $activity->can('manage', $userid)
            && has_capability('mod/opencastvideo:upload', \core\context\course::instance($activity->courseid), $userid);
    }

    /**
     * Whether the activity still shows what it showed when the upload was started, or an older upload.
     *
     * @param \stdClass $upload
     * @param \stdClass $record Row of the activity
     * @return bool
     */
    private static function is_unchanged(\stdClass $upload, \stdClass $record): bool {
        global $DB;
        $current = (string) $record->oceventid;
        return in_array($current, ['', (string) $upload->replaces, (string) $upload->oceventid], true)
            || $DB->record_exists_select(
                'opencastvideo_uploads',
                'opencastvideoid = ? AND oceventid = ? AND id < ?',
                [$record->id, $current, $upload->id]
            );
    }

    /**
     * Sends the files and starts the workflow.
     *
     * @param \stdClass $upload
     * @return string Id of the video
     */
    private static function ingest(\stdClass $upload): string {
        $client = \core\di::get(api_client::class);
        if ($upload->oceventid && self::has_arrived($client, $upload->oceventid)) {
            return $upload->oceventid;
        }
        if (!$upload->ocseriesid) {
            self::change($upload, ['ocseriesid' => self::new_series($client, $upload)]);
        }
        $package = $client->ingest_create();
        if (!preg_match('/<(?:\w+:)?mediapackage\b[^>]*\sid="([^"]+)"/', $package, $found)) {
            throw new api_exception(502, 'The media package has no id');
        }
        $package = $client->ingest_catalog($package, self::dublincore($upload));
        $clips = json_decode($upload->clips, true);
        $count = array_count_values(array_column($clips, 'kind'));
        $options = [];
        foreach ($clips as $number => $clip) {
            $joined = $count[$clip['kind']] > 1;
            $flavor = $clip['kind'] . ($joined ? '/part' : '/source');
            // The workflow joins the clips in the order of their names.
            $name = sprintf('%s-%03d.%s', $clip['kind'], $number + 1, $clip['extension']);
            $package = $client->ingest_track($package, $flavor, self::path($upload, $number), $name);
            if ($joined) {
                $options['join' . $clip['kind']] = 'true';
            }
        }
        $workflow = $options ? trim((string) get_config('mod_opencastvideo', 'joinworkflow')) : $upload->workflow;
        // The answer to this request can be lost. Then the next attempt asks for this id before it sends everything again.
        self::change($upload, ['oceventid' => $found[1]]);
        $client->ingest_start($package, $workflow, $options + ['straightToPublishing' => 'true']);
        return $found[1];
    }

    /**
     * Whether Opencast knows a recording from an earlier attempt.
     *
     * @param api_client $client
     * @param string $eventid
     * @return bool
     */
    private static function has_arrived(api_client $client, string $eventid): bool {
        try {
            $client->get_event($eventid);
            return true;
        } catch (api_exception $e) {
            if ($e->status !== 404) {
                throw $e;
            }
            return false;
        }
    }

    /**
     * Creates a series with the name of the course.
     *
     * @param api_client $client
     * @param \stdClass $upload
     * @return string
     */
    private static function new_series(api_client $client, \stdClass $upload): string {
        $course = get_course($upload->course);
        $context = \core\context\course::instance($course->id);
        $title = format_string($course->fullname, true, ['context' => $context, 'escape' => false]);
        $roles = [];
        $account = $client->get_account();
        $roles[] = $account['userrole'] ?? '';
        $roles[] = access::opencast_role((int) $upload->userid);
        $acl = [];
        foreach (array_unique(array_filter($roles)) as $role) {
            $acl[] = ['allow' => true, 'action' => 'read', 'role' => $role];
            $acl[] = ['allow' => true, 'action' => 'write', 'role' => $role];
        }
        $seriesid = $client->create_series($title, $acl);
        access::remember_series((int) $course->id, $seriesid, $title, (int) $upload->userid, true);
        return $seriesid;
    }

    /**
     * Title and other data of the recording.
     *
     * @param \stdClass $upload
     * @return string XML
     */
    private static function dublincore(\stdClass $upload): string {
        $terms = 'http://purl.org/dc/terms/';
        $writer = new \XMLWriter();
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('dublincore');
        $writer->writeAttribute('xmlns', 'http://www.opencastproject.org/xsd/1.0/dublincore/');
        $writer->writeAttribute('xmlns:dcterms', $terms);
        $writer->writeElement('dcterms:title', $upload->title);
        if ((string) $upload->presenter !== '') {
            $writer->writeElement('dcterms:creator', $upload->presenter);
        }
        $writer->writeElement('dcterms:created', gmdate('Y-m-d\TH:i:s\Z', (int) $upload->timecreated));
        $writer->writeElement('dcterms:isPartOf', $upload->ocseriesid);
        $writer->endElement();
        $writer->endDocument();
        return $writer->outputMemory();
    }

    /**
     * Shows the recording in its activity.
     *
     * An activity that shows a video already keeps it until the new one can be watched. It also keeps a video that somebody has
     * chosen in the meantime.
     *
     * @param \stdClass $upload
     * @param bool $ready
     */
    private static function attach(\stdClass $upload, bool $ready): void {
        global $DB;
        $record = $DB->get_record('opencastvideo', ['id' => $upload->opencastvideoid]);
        if (!$record || !self::is_allowed($upload)) {
            return;
        }
        $replace = $ready ? self::is_unchanged($upload, $record) : !$record->oceventid;
        if ($record->displaymode === activity::MODE_SERIES && !$record->ocseriesid) {
            $DB->set_field('opencastvideo', 'ocseriesid', $upload->ocseriesid, ['id' => $record->id]);
        } else if ($record->displaymode === activity::MODE_SINGLE && $replace) {
            $DB->set_field('opencastvideo', 'oceventid', $upload->oceventid, ['id' => $record->id]);
        }
        $titles = [];
        $start = 0;
        foreach (json_decode($upload->clips, true) as $clip) {
            if ($clip['kind'] === self::CAMERA) {
                $titles[] = ['seconds' => $start, 'title' => $clip['title'] ?: pathinfo($clip['name'], PATHINFO_FILENAME)];
                $start += $clip['duration'];
            }
        }
        $event = library::get_event($upload->oceventid);
        if (count($titles) > 1 && $event && !chapters::get((int) $record->id, $event->oceventid)) {
            chapters::save((int) $record->id, $event, $titles);
        }
    }

    /**
     * Notes the state of the videos Opencast is working on.
     */
    public static function check_processing(): void {
        global $DB;
        $processing = $DB->get_records(
            'opencastvideo_uploads',
            ['status' => self::PROCESSING],
            'timemodified',
            '*',
            0,
            100
        );
        foreach ($processing as $upload) {
            $event = library::refresh_event($upload->oceventid);
            if ($event && $event->status === library::READY) {
                self::change($upload, ['status' => self::DONE]);
                self::attach($upload, true);
                self::tell($upload, 'uploadready');
            } else if ($event && in_array($event->status, [library::FAILED, library::MISSING], true)) {
                self::fail($upload, get_string('error_processing', 'mod_opencastvideo'));
            } else {
                // The others come first the next time.
                self::change($upload, []);
            }
        }
    }

    /**
     * Gives an upload up.
     *
     * @param \stdClass $upload
     * @param string $reason
     */
    private static function fail(\stdClass $upload, string $reason): void {
        self::change($upload, ['status' => self::FAILED, 'error' => $reason]);
        self::delete_files((int) $upload->id);
        self::tell($upload, 'uploadfailed');
    }

    /**
     * Tells the person who uploaded what has become of it.
     *
     * @param \stdClass $upload
     * @param string $name Of the message
     */
    private static function tell(\stdClass $upload, string $name): void {
        $activity = $upload->opencastvideoid ? activity::from_id((int) $upload->opencastvideoid) : null;
        if ($activity) {
            $data = ['video' => $upload->title, 'reason' => (string) ($upload->error ?? '')];
            $url = $activity->url($name === 'uploadready' ? 'view' : 'studio');
            notifier::message($name, $activity, (int) $upload->userid, 0, $data, $url);
        }
    }

    /**
     * Uploads of an activity, newest first.
     *
     * @param activity $activity
     * @return \stdClass[]
     */
    public static function of_activity(activity $activity): array {
        global $DB;
        return $DB->get_records(
            'opencastvideo_uploads',
            ['opencastvideoid' => $activity->id],
            'timecreated DESC, id DESC',
            '*',
            0,
            20
        );
    }

    /**
     * Deletes files that nobody finishes, and old rows.
     */
    public static function clean_up(): void {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $old = $DB->get_records_select(
            'opencastvideo_uploads',
            '(status = :receiving AND timemodified < :days) OR (status = :failed AND timemodified < :weeks)',
            ['receiving' => self::RECEIVING, 'days' => $now - 3 * DAYSECS, 'failed' => self::FAILED, 'weeks' => $now - 2 * WEEKSECS]
        );
        foreach ($old as $upload) {
            self::delete($upload);
        }
        self::end_forgotten($now - DAYSECS);
    }

    /**
     * Gives up the uploads whose background task is gone. They could not be removed, and would count for the limit for ever.
     *
     * @param int $before Time of the last change
     */
    private static function end_forgotten(int $before): void {
        global $DB;
        $where = ['queued' => self::QUEUED, 'before' => $before];
        $queued = $DB->get_records_select('opencastvideo_uploads', 'status = :queued AND timemodified < :before', $where);
        if (!$queued) {
            return;
        }
        foreach (\core\task\manager::get_adhoc_tasks('\mod_opencastvideo\task\send_upload') as $task) {
            unset($queued[$task->get_custom_data()->id ?? 0]);
        }
        foreach ($queued as $upload) {
            self::fail($upload, get_string('error_storage', 'mod_opencastvideo'));
        }
    }
}
