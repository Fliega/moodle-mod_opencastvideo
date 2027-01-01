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

namespace mod_opencastvideo\local;

use mod_opencastvideo\tests\fake_opencast;
use mod_opencastvideo\tests\testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\uploads::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\task\send_upload::class)]
/**
 * A recording goes in pieces to Moodle and from there to Opencast.
 *
 * @covers     \mod_opencastvideo\local\uploads
 * @covers     \mod_opencastvideo\task\send_upload
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class uploads_test extends testcase {
    /**
     * Data of a clip.
     *
     * @param string $name
     * @param string $kind
     * @param int $size
     * @return array
     */
    private static function clip(string $name, string $kind = uploads::CAMERA, int $size = 10): array {
        return ['name' => $name, 'size' => $size, 'kind' => $kind, 'title' => '', 'duration' => 30];
    }

    /**
     * Starts an upload.
     *
     * @param activity $activity
     * @param array $clips
     * @param string $seriesid
     * @return \stdClass
     */
    private function start(activity $activity, array $clips, string $seriesid = ''): \stdClass {
        return uploads::start($activity, $this->login('teacher'), [
            'title' => 'Uploaded & new', 'presenter' => 'Sarah <J>', 'seriesid' => $seriesid, 'workflow' => 'evil',
            'clips' => $clips,
        ]);
    }

    /**
     * Sends a piece.
     *
     * @param \stdClass $upload
     * @param int $clip
     * @param int $offset
     * @param string $data
     * @return int New size
     */
    private static function piece(\stdClass $upload, int $clip, int $offset, string $data): int {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $data);
        rewind($stream);
        return uploads::write($upload, $clip, $offset, $stream);
    }

    /**
     * Runs the background task.
     */
    private function run_task(): void {
        ob_start();
        try {
            $this->runAdhocTasks('\mod_opencastvideo\task\send_upload');
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The whole way with camera and slides into an empty activity.
     */
    public function test_way(): void {
        global $CFG, $DB;
        $activity = $this->activity(['oceventid' => '']);
        $upload = $this->start($activity, [self::clip('cam.mp4'), self::clip('slides.mp4', uploads::SLIDES, 4)]);
        $this->assertSame('schedule-and-upload', $upload->workflow);
        $this->assertSame(6, self::piece($upload, 0, 0, 'abcdef'));
        // The same piece again, after a lost answer, and too much data change nothing.
        $this->assertSame(6, self::piece($upload, 0, 0, 'abcdef'));
        $this->assertSame(10, self::piece($upload, 0, 6, 'ghijklmnop'));
        try {
            uploads::finish($upload);
            $this->fail('The second file is missing');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_incomplete', $e->errorcode);
        }
        self::piece($upload, 1, 0, 'wxyz');
        uploads::finish($upload);
        $sink = $this->redirectMessages();
        $this->run_task();
        $row = $DB->get_record('opencastvideo_uploads', ['id' => $upload->id]);
        $this->assertSame([uploads::PROCESSING, 'video-uploaded'], [$row->status, $row->oceventid]);
        $this->assertDirectoryDoesNotExist("$CFG->dataroot/mod_opencastvideo/$upload->id");
        $this->assertSame('video-uploaded', $DB->get_field('opencastvideo', 'oceventid', ['id' => $activity->id]));
        $this->assertSame('A & B', $this->server->series[$row->ocseriesid]);
        $catalog = $this->server->posts['/ingest/addDCCatalog'][0]['dublinCore'];
        $this->assertStringContainsString('Uploaded &amp; new', $catalog);
        $this->assertSame(
            ['presenter/source', 'presentation/source'],
            array_column($this->server->posts['/ingest/addTrack'], 'flavor')
        );
        $this->assertCount(0, $sink->get_messages());
        $this->server->events['video-uploaded'] = $this->server->event(
            'video-uploaded',
            'Uploaded & new',
            fake_opencast::SERIES,
            '2026-10-26T08:00:00Z'
        );
        uploads::check_processing();
        $this->assertSame(uploads::DONE, $DB->get_field('opencastvideo_uploads', 'status', ['id' => $upload->id]));
        $this->assertSame([$this->people['teacher']->id], array_column($sink->get_messages(), 'useridto'));
    }

    /**
     * Several clips need the workflow that joins them, and they become chapters.
     */
    public function test_join(): void {
        $activity = $this->activity(['oceventid' => '']);
        $clips = [self::clip('one.mp4'), self::clip('two.mp4')];
        try {
            $this->start($activity, $clips);
            $this->fail('Joining is not set up');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_cannotjoin', $e->errorcode);
        }
        set_config('joinworkflow', 'join', 'mod_opencastvideo');
        $upload = $this->start($activity, $clips);
        self::piece($upload, 0, 0, '0123456789');
        self::piece($upload, 1, 0, '0123456789');
        uploads::finish($upload);
        $this->run_task();
        $sent = $this->server->posts['/ingest/ingest/join'][0];
        $this->assertSame('true', $sent['joinpresenter']);
        $this->assertSame(['one', 'two'], array_column(chapters::get($activity->id, 'video-uploaded'), 'title'));
    }

    /**
     * A server that is down is asked again later. A clear refusal ends the upload.
     */
    public function test_failures(): void {
        global $DB;
        $activity = $this->activity();
        $upload = $this->start($activity, [self::clip('a.mp4', uploads::CAMERA, 1)]);
        self::piece($upload, 0, 0, 'a');
        uploads::finish($upload);
        $this->server->status = 503;
        try {
            uploads::send((int) $upload->id);
            $this->fail('The task must be repeated');
        } catch (\mod_opencastvideo\opencast\api_exception $e) {
            $this->assertTrue($e->is_temporary());
        }
        $this->assertSame(uploads::QUEUED, $DB->get_field('opencastvideo_uploads', 'status', ['id' => $upload->id]));
        $sink = $this->redirectMessages();
        $this->server->status = 403;
        $this->expectOutputRegex('/403/');
        uploads::send((int) $upload->id);
        $this->assertSame(uploads::FAILED, $DB->get_field('opencastvideo_uploads', 'status', ['id' => $upload->id]));
        $this->assertCount(1, $sink->get_messages());
        $this->assertSame(fake_opencast::LECTURE, $DB->get_field('opencastvideo', 'oceventid', ['id' => $activity->id]));
    }

    /**
     * A new recording does not push out a video that a colleague has chosen meanwhile, and needs the right until the end.
     */
    public function test_changes_while_processing(): void {
        global $DB;
        $activity = $this->activity();
        $this->server->events['video-uploaded'] = $this->server->event(
            'video-uploaded',
            'New',
            fake_opencast::SERIES,
            '2026-10-26T08:00:00Z'
        );
        $this->redirectMessages();
        $show = fn(): string => $DB->get_field('opencastvideo', 'oceventid', ['id' => $activity->id]);
        $upload = $this->start($activity, [self::clip('a.mp4', uploads::CAMERA, 1)]);
        $again = ['status' => uploads::PROCESSING, 'oceventid' => 'video-uploaded', 'id' => $upload->id];
        $this->setUser(null);
        $DB->update_record('opencastvideo_uploads', $again);
        $DB->set_field('opencastvideo', 'oceventid', fake_opencast::SECOND, ['id' => $activity->id]);
        uploads::check_processing();
        $this->assertSame(fake_opencast::SECOND, $show());
        $DB->set_field('opencastvideo', 'oceventid', fake_opencast::LECTURE, ['id' => $activity->id]);
        $DB->update_record('opencastvideo_uploads', $again);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $upload->userid]);
        uploads::check_processing();
        $this->assertSame(fake_opencast::LECTURE, $show());
        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, ['userid' => $upload->userid]);
        $DB->update_record('opencastvideo_uploads', $again);
        uploads::check_processing();
        $this->assertSame('video-uploaded', $show());
    }

    /**
     * Uploads that wait for Opencast count for the limit too, and a failed one leaves no files.
     */
    public function test_limit(): void {
        global $CFG, $DB;
        $activity = $this->activity();
        $upload = $this->start($activity, [self::clip('a.mp4', uploads::CAMERA, 1)]);
        self::piece($upload, 0, 0, 'a');
        uploads::finish($upload);
        $this->redirectMessages();
        $this->server->status = 403;
        $this->expectOutputRegex('/403/');
        uploads::send((int) $upload->id);
        $this->assertDirectoryDoesNotExist("$CFG->dataroot/mod_opencastvideo/$upload->id");
        $this->server->status = 200;
        for ($i = 0; $i < 5; $i++) {
            $this->start($activity, [self::clip('a.mp4')]);
        }
        $DB->set_field('opencastvideo_uploads', 'status', uploads::QUEUED, ['status' => uploads::RECEIVING]);
        try {
            $this->start($activity, [self::clip('a.mp4')]);
            $this->fail('Too many files are waiting');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_openuploads', $e->errorcode);
        }
    }

    /**
     * What is refused.
     *
     * @dataProvider refused
     * @param array[] $clips
     * @param string $seriesid
     * @param string $error
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refused')]
    public function test_refused(array $clips, string $seriesid, string $error): void {
        set_config('maxuploadsize', 1, 'mod_opencastvideo');
        $activity = $this->activity();
        try {
            $this->start($activity, $clips, $seriesid);
            $this->fail('This must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame($error, $e->errorcode);
        }
    }

    /**
     * Uploads that are not possible.
     *
     * @return array[]
     */
    public static function refused(): array {
        return [
            'nothing' => [[], '', 'error_clips'],
            'a script' => [[self::clip('a.php')], '', 'error_filetype'],
            'an empty file' => [[self::clip('a.mp4', uploads::CAMERA, 0)], '', 'error_filetype'],
            'too large' => [[self::clip('a.mp4', uploads::CAMERA, 2 * 1024 ** 3)], '', 'error_toolarge'],
            'series of somebody else' => [[self::clip('a.mp4')], fake_opencast::FOREIGN_SERIES, 'error_noaccess'],
        ];
    }

    /**
     * Uploads belong to one person, and learners have none.
     */
    public function test_owner(): void {
        $activity = $this->activity();
        $upload = $this->start($activity, [self::clip('a.mp4')]);
        $this->assertSame((int) $upload->id, (int) uploads::own((int) $upload->id, (int) $this->people['teacher']->id)->id);
        try {
            uploads::own((int) $upload->id, (int) $this->people['tutor']->id);
            $this->fail('This upload belongs to somebody else');
        } catch (\dml_missing_record_exception) {
            $this->expectException(\required_capability_exception::class);
        }
        uploads::start($activity, $this->login('anna'), [
            'title' => 'A', 'presenter' => '', 'seriesid' => '', 'workflow' => '', 'clips' => [self::clip('a.mp4')],
        ]);
    }

    /**
     * Upload with one small file that waits for the background task.
     *
     * @param activity $activity
     * @return \stdClass
     */
    private function queued(activity $activity): \stdClass {
        $upload = $this->start($activity, [self::clip('a.mp4', uploads::CAMERA, 1)]);
        self::piece($upload, 0, 0, 'a');
        uploads::finish($upload);
        return $upload;
    }

    /**
     * Present row of an upload.
     *
     * @param \stdClass $upload
     * @return \stdClass
     */
    private static function now(\stdClass $upload): \stdClass {
        global $DB;
        return $DB->get_record('opencastvideo_uploads', ['id' => $upload->id], '*', MUST_EXIST);
    }

    /**
     * If the answer of Opencast is lost after it has taken a recording, the next attempt does not send a second one.
     */
    public function test_lost_answer(): void {
        $activity = $this->activity(['oceventid' => '']);
        $upload = $this->queued($activity);
        $this->server->lost = '/ingest/ingest/';
        try {
            uploads::send((int) $upload->id);
            $this->fail('The task must be repeated');
        } catch (\mod_opencastvideo\opencast\api_exception $e) {
            $this->assertSame(504, $e->status);
        }
        $this->server->lost = '';
        uploads::send((int) $upload->id);
        $this->assertCount(1, $this->server->posts['/ingest/addTrack']);
        $this->assertSame([uploads::PROCESSING, 'video-uploaded'], [self::now($upload)->status, self::now($upload)->oceventid]);
        $this->assertSame('video-uploaded', activity::from_id($activity->id)->record->oceventid);
    }

    /**
     * If Opencast does not know the recording of the first attempt, everything is sent again.
     */
    public function test_lost_request(): void {
        $upload = $this->queued($this->activity(['oceventid' => '']));
        $this->server->lost = '/ingest/ingest/';
        try {
            uploads::send((int) $upload->id);
            $this->fail('The task must be repeated');
        } catch (\mod_opencastvideo\opencast\api_exception) {
            unset($this->server->events['video-uploaded']);
        }
        $this->server->lost = '';
        uploads::send((int) $upload->id);
        $this->assertCount(2, $this->server->posts['/ingest/addTrack']);
        $this->assertSame(uploads::PROCESSING, self::now($upload)->status);
        $this->assertCount(1, $this->server->posts['/api/series']);
    }

    /**
     * An error in the code ends an upload too. Else it would wait for ever and count for the limit.
     */
    public function test_unexpected_error(): void {
        global $CFG;
        $upload = $this->queued($this->activity());
        $sink = $this->redirectMessages();
        $this->server->error = new \TypeError('Unsupported operand in /var/www/client.php');
        $attempts = 0;
        do {
            try {
                uploads::send((int) $upload->id);
                $repeated = false;
            } catch (\TypeError) {
                $repeated = true;
            }
        } while ($repeated && ++$attempts < 20);
        $this->expectOutputRegex('/Unsupported operand/');
        $row = self::now($upload);
        $this->assertSame([uploads::FAILED, 7], [$row->status, $attempts]);
        $this->assertDirectoryDoesNotExist("$CFG->dataroot/mod_opencastvideo/$upload->id");
        $texts = $row->error . json_encode($sink->get_messages());
        foreach (['operand', '/var/www', 'opencast.example.com', 'secret'] as $detail) {
            $this->assertStringNotContainsString($detail, $texts);
        }
        uploads::delete($row);
    }

    /**
     * An upload whose task has got lost is given up. One that still has its task is left alone, however long it waits.
     */
    public function test_lost_task(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(time());
        $activity = $this->activity();
        $lost = $this->queued($activity);
        $DB->delete_records('task_adhoc', ['component' => 'mod_opencastvideo']);
        $waiting = $this->queued($activity);
        $sink = $this->redirectMessages();
        uploads::clean_up();
        $this->assertSame(uploads::QUEUED, self::now($lost)->status);
        $clock->bump(2 * DAYSECS);
        uploads::clean_up();
        $this->assertSame([uploads::FAILED, uploads::QUEUED], [self::now($lost)->status, self::now($waiting)->status]);
        $this->assertSame([$this->people['teacher']->id], array_column($sink->get_messages(), 'useridto'));
    }

    /**
     * The recording belongs to the course: it reaches Opencast although the activity was deleted, unless the person has left.
     */
    public function test_deleted_activity(): void {
        global $DB;
        $activity = $this->activity(['oceventid' => '']);
        $upload = $this->queued($activity);
        $second = $this->queued($activity);
        opencastvideo_delete_instance($activity->id);
        $this->setUser(null);
        uploads::send((int) $upload->id);
        $this->assertSame(uploads::PROCESSING, self::now($upload)->status);
        $this->assertArrayHasKey('video-uploaded', $this->server->events);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $upload->userid]);
        uploads::send((int) $second->id);
        $this->assertSame(uploads::FAILED, self::now($second)->status);
        $this->assertCount(1, $this->server->posts['/ingest/addTrack']);
    }

    /**
     * Many recordings that Opencast does not finish do not keep Moodle from noticing the ones that are ready.
     */
    public function test_many_processing(): void {
        global $DB;
        $activity = $this->activity();
        $upload = $this->start($activity, [self::clip('a.mp4')]);
        $clock = $this->mock_clock_with_frozen(time() + HOURSECS);
        $row = (array) $upload;
        unset($row['id']);
        $stuck = ['status' => uploads::PROCESSING, 'oceventid' => fake_opencast::PROCESSING] + $row;
        $DB->insert_records('opencastvideo_uploads', array_fill(0, 100, $stuck));
        $ready = ['id' => $upload->id, 'status' => uploads::PROCESSING, 'oceventid' => fake_opencast::SECOND];
        $DB->update_record('opencastvideo_uploads', $ready + ['timemodified' => $clock->time()]);
        $this->redirectMessages();
        uploads::check_processing();
        $clock->bump(MINSECS);
        uploads::check_processing();
        $this->assertSame(uploads::DONE, self::now($upload)->status);
    }
}
