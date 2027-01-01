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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\library::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\index::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\manifest::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\previews::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\syncer::class)]
/**
 * Videos and series are known to Moodle and stay up to date.
 *
 * @covers     \mod_opencastvideo\local\library
 * @covers     \mod_opencastvideo\local\index
 * @covers     \mod_opencastvideo\local\manifest
 * @covers     \mod_opencastvideo\local\previews
 * @covers     \mod_opencastvideo\local\syncer
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class library_test extends testcase {
    /**
     * A series shows its videos from the first to the last, with new ones.
     */
    public function test_series(): void {
        global $DB;
        $activity = $this->activity(['displaymode' => activity::MODE_SERIES]);
        $titles = array_column(library::events($activity), 'title');
        $this->assertSame(['Sorting lists', 'Graphs & trees'], array_values(array_filter(
            $titles,
            static fn(string $title): bool => $title !== 'Heaps'
        )));
        $this->assertSame('Algorithms & Data', $DB->get_field('opencastvideo_series', 'title', ['course' => $this->course->id]));
        $DB->insert_record('opencastvideo_events', [
            'oceventid' => 'broken', 'ocseriesid' => fake_opencast::SERIES, 'title' => 'Broken upload', 'status' => library::FAILED,
        ]);
        $this->assertNotContains('Broken upload', array_column(library::events($activity), 'title'));
        $this->server->events['new'] = $this->server->event('new', 'New one', fake_opencast::SERIES, '2026-11-01T08:00:00Z');
        library::refresh_series(fake_opencast::SERIES);
        $this->assertContains('New one', array_column(library::events($activity), 'title'));
    }

    /**
     * Answers are kept for a few minutes. A video that is gone is marked, and a server that is down changes nothing.
     */
    public function test_cache_and_failures(): void {
        $activity = $this->activity();
        library::episode(fake_opencast::LECTURE);
        $before = count($this->server->requests);
        library::episode(fake_opencast::LECTURE);
        $this->assertCount($before, $this->server->requests);

        $this->server->status = 503;
        $this->assertSame(library::READY, library::refresh_event(fake_opencast::LECTURE)->status);
        $this->server->status = 0;
        unset($this->server->events[fake_opencast::LECTURE]);
        $this->assertNull(library::episode(fake_opencast::LECTURE, true));
        $this->assertSame(library::MISSING, library::get_event(fake_opencast::LECTURE)->status);
        $this->assertNotNull(library::event_of($activity, ''));
    }

    /**
     * Captions and slides are read once, and again after a change.
     */
    public function test_index(): void {
        global $DB;
        $this->activity();
        $event = library::get_event(fake_opencast::LECTURE);
        $this->assertTrue(index::ensure($event));
        $this->assertSame(['en'], index::languages($event->oceventid));
        $this->assertCount(4, index::cues($event->oceventid, 'en'));
        $this->assertSame(['Introduction', 'Merge sort', 'Summary'], array_column(index::slide_texts($event->oceventid), 'text'));
        $before = count($this->server->requests);
        $this->assertTrue(index::ensure(library::get_event(fake_opencast::LECTURE)));
        $this->assertCount($before, $this->server->requests);
        $this->server->events[fake_opencast::LECTURE]['publications'][0]['media'][2]['url'] .= '?signed=2';
        library::refresh_event(fake_opencast::LECTURE);
        $this->assertGreaterThan(0, (int) $DB->get_field('opencastvideo_events', 'timeindexed', ['id' => $event->id]));
        $this->server->events[fake_opencast::LECTURE]['publications'][0]['media'][2]['url'] = 'https://a.example/2/captions.vtt';
        library::refresh_event(fake_opencast::LECTURE);
        $this->assertSame(0, (int) $DB->get_field('opencastvideo_events', 'timeindexed', ['id' => $event->id]));
    }

    /**
     * The player gets two streams, captions of Moodle and the slides.
     */
    public function test_manifest(): void {
        $this->connect(['signing' => 'key', 'signkeyid' => 'moodle', 'signsecret' => 'secret']);
        $activity = $this->activity();
        $event = library::get_event(fake_opencast::LECTURE);
        index::ensure($event);
        $manifest = manifest::build($activity, library::get_event(fake_opencast::LECTURE), library::episode($event->oceventid));
        $this->assertCount(2, $manifest['streams']);
        $this->assertSame('mainAudio', $manifest['streams'][0]['role']);
        $this->assertStringContainsString('signature=', $manifest['streams'][0]['sources']['mp4'][0]['src']);
        $this->assertStringContainsString('/mod/opencastvideo/captions.php', $manifest['captions'][0]['url']);
        $this->assertCount(3, $manifest['frameList']['frames']);
        foreach ([0 => 0, 19 => 0, 20 => 20, 25 => 20, 59 => 40] as $second => $slide) {
            $this->assertStringContainsString("slide$slide.jpg", previews::slide_url($event, $second));
        }
        $this->assertSame('image/jpeg', previews::file($event)->get_mimetype());
    }

    /**
     * The task finds new videos of series that are in use.
     */
    public function test_task(): void {
        $activity = $this->activity(['displaymode' => activity::MODE_SERIES]);
        $this->server->events['new'] = $this->server->event('new', 'New one', fake_opencast::SERIES, '2026-11-01T08:00:00Z');
        $this->mock_clock_with_frozen(time() + DAYSECS);
        \cache_helper::purge_by_definition('mod_opencastvideo', 'refreshed');
        ob_start();
        \core\task\manager::get_scheduled_task('\mod_opencastvideo\task\sync_videos')->execute();
        ob_end_clean();
        $this->assertContains('New one', array_column(library::events($activity), 'title'));
    }

    /**
     * A video is learned later if Opencast did not answer when the activity was saved. One that is gone is asked for once.
     */
    public function test_task_unknown_video(): void {
        global $DB;
        $activity = $this->activity();
        $this->activity(['oceventid' => fake_opencast::SECOND]);
        $DB->delete_records('opencastvideo_events');
        unset($this->server->events[fake_opencast::SECOND]);
        $this->assertNull(library::event_of($activity, ''));
        ob_start();
        \core\task\manager::get_scheduled_task('\mod_opencastvideo\task\sync_videos')->execute();
        ob_end_clean();
        $this->assertSame(library::READY, library::event_of($activity, '')->status);
        $this->assertSame(library::MISSING, library::get_event(fake_opencast::SECOND)->status);
    }
    /**
     * The words of a recording that Opencast has taken back can no longer be read.
     */
    public function test_taken_back(): void {
        global $DB;
        $activity = $this->activity();
        $event = library::get_event(fake_opencast::LECTURE);
        $this->assertTrue(index::ensure($event));
        $lang = (string) array_key_first(manifest::languages($activity, $event));
        $this->assertNotSame([], manifest::cues($activity, $event, $lang));
        unset($this->server->events[fake_opencast::LECTURE]);
        \cache::make('mod_opencastvideo', 'episodes')->purge();
        $event = library::refresh_event(fake_opencast::LECTURE);
        $this->assertSame(library::MISSING, $event->status);
        $this->assertSame(0, $DB->count_records('opencastvideo_index', ['oceventid' => fake_opencast::LECTURE]));
        $this->assertSame([[], []], [manifest::languages($activity, $event), manifest::cues($activity, $event, $lang)]);
        $this->assertNull(\mod_opencastvideo\local\previews::file($event));
    }

    /**
     * Captions of a video that no activity shows are deleted after a week, those in use stay.
     */
    public function test_clean_up(): void {
        global $DB;
        $this->activity();
        $unused = $this->activity(['oceventid' => fake_opencast::SECOND]);
        foreach ([fake_opencast::LECTURE, fake_opencast::SECOND] as $id) {
            index::ensure(library::get_event($id));
            $DB->insert_record('opencastvideo_index', [
                'oceventid' => $id, 'sourcetype' => index::CAPTION, 'startms' => 0, 'endms' => 1, 'content' => 'Text',
            ]);
        }
        opencastvideo_delete_instance((int) $unused->record->id);
        library::clean_up();
        $this->assertNotNull(library::get_event(fake_opencast::SECOND));
        $this->mock_clock_with_frozen(time() + 8 * DAYSECS);
        library::clean_up();
        $this->assertNull(library::get_event(fake_opencast::SECOND));
        $this->assertFalse($DB->record_exists('opencastvideo_index', ['oceventid' => fake_opencast::SECOND]));
        $this->assertNotNull(library::get_event(fake_opencast::LECTURE));
        $this->assertTrue($DB->record_exists('opencastvideo_index', ['oceventid' => fake_opencast::LECTURE]));
    }

    /**
     * Two activities show the same video. Deleting one leaves the video, its words and the work in the other.
     */
    public function test_shared_video(): void {
        global $DB;
        $first = $this->activity(['name' => 'Week 1']);
        $second = $this->activity(['name' => 'Revision']);
        $event = library::get_event(fake_opencast::LECTURE);
        index::ensure($event);
        $anna = $this->login('anna');
        foreach ([$first, $second] as $activity) {
            (new notes($activity, $anna))->add($event, 5, 'Note for ' . $activity->name(), true);
            (new progress($activity, $anna))->report($event, 10, [0]);
        }
        opencastvideo_delete_instance($first->id);
        $this->mock_clock_with_frozen(time() + 30 * DAYSECS);
        library::clean_up();
        $this->assertCount(4, index::cues($event->oceventid, 'en'));
        $notes = new notes($second, $anna);
        $this->assertSame(['Note for Revision'], array_column($notes->get(), 'content'));
        $this->assertNotNull($notes->image(array_values($notes->get())[0]));
        $this->assertSame(1, $DB->count_records('opencastvideo_analytics'));
        $this->assertSame(1, $DB->count_records('opencastvideo_notes'));
        $this->assertSame(1, $DB->count_records('files', ['filearea' => notes::FILEAREA, 'filename' => 'slide.jpg']));
    }

    /**
     * Whatever Opencast says about a video fits into the table, and signs of mathematics are no tags.
     */
    public function test_strange_answers(): void {
        $this->activity();
        $event = &$this->server->events[fake_opencast::LECTURE];
        $event['title'] = 'Why p<0.05 & n>30 ' . str_repeat('ä', 300);
        $event['presenter'] = array_fill(0, 40, 'Sarah <J> Jenkins');
        $type = 'video/mp4; codecs="avc1.640028, mp4a.40.2"; profiles="isom,iso2,mp41"';
        $event['publications'][0]['media'][1]['mediatype'] = $type;
        $row = library::refresh_event(fake_opencast::LECTURE);
        $this->assertStringStartsWith('Why p<0.05 & n>30 ä', $row->title);
        $this->assertSame(255, \core_text::strlen($row->title));
        $this->assertStringStartsWith('Sarah <J> Jenkins, ', $row->presenter);
        $event['publications'][0]['media'][] = ['flavor' => 'audio/delivery', 'mediatype' => 'audio/' . str_repeat('x', 80),
            'has_audio' => true, 'has_video' => false, 'url' => 'https://opencast.example.com/static/a.mp3'];
        $this->assertSame(50, strlen((string) library::refresh_event(fake_opencast::LECTURE)->audiotype));
    }
}
