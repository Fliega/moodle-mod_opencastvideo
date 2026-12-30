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

namespace mod_opencastvideo\external;

use core_external\external_api;
use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\enrichment;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\tests\fake_opencast;
use mod_opencastvideo\tests\testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\external\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\external\course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\external\notes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\external\player::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\external\questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\external\studio::class)]
/**
 * Every web service is called as a stranger, as a learner and as a teacher.
 *
 * @covers     \mod_opencastvideo\external\base
 * @covers     \mod_opencastvideo\external\course
 * @covers     \mod_opencastvideo\external\notes
 * @covers     \mod_opencastvideo\external\player
 * @covers     \mod_opencastvideo\external\questions
 * @covers     \mod_opencastvideo\external\studio
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class services_test extends testcase {
    /** @var string[] What learners may call. Everything else needs a teacher. */
    private const LEARNER = [
        'get_video', 'get_transcript', 'save_progress', 'toggle_moment', 'answer_poll', 'get_notes', 'save_note', 'delete_note',
        'get_questions', 'ask_question', 'reply_question', 'support_question', 'search', 'create_podcast', 'delete_podcast',
    ];

    /** @var activity */
    private activity $activity;

    /**
     * Class and method of all services.
     *
     * @return array[]
     */
    private static function services(): array {
        $functions = [];
        require(__DIR__ . '/../../db/services.php');
        $list = [];
        foreach ($functions as $name => $function) {
            $list[substr($name, strlen('mod_opencastvideo_'))] = [$function['classname'], $function['methodname']];
        }
        return $list;
    }

    /**
     * Fills the activity and gives arguments that work for a teacher.
     *
     * @return array[]
     */
    private function arguments(): array {
        global $DB;
        foreach (['guestlinks', 'podcasts'] as $name) {
            set_config($name, 1, 'mod_opencastvideo');
        }
        $this->activity = $this->activity();
        $event = library::get_event(fake_opencast::LECTURE);
        $teacher = (int) $this->people['teacher']->id;
        $anna = new interactions($this->activity, $this->login('anna'));
        $question = (int) $anna->ask($event, 5, 'What is "a < b"?')->id;
        $posts = new interactions($this->activity, $this->login('teacher'));
        $poll = (int) $posts->save_poll($event, 0, 20, 'Clear?', ['Yes', 'No'])->id;
        $other = (int) $posts->save_poll($event, 0, 30, 'Clear?', ['Yes', 'No'])->id;
        $text = (int) $DB->insert_record('opencastvideo_aicache', [
            'opencastvideoid' => $this->activity->id, 'oceventid' => $event->oceventid, 'type' => enrichment::SUMMARY,
            'lang' => 'en', 'provider' => 'test', 'status' => enrichment::READY, 'content' => 'Text', 'published' => 0,
            'usermodified' => $teacher, 'timecreated' => 1, 'timemodified' => 1,
        ]);
        $url = \mod_opencastvideo\local\tokens::create_guest($this->activity, $event, $teacher, 'Guest', 2);
        $this->assertNotEmpty($url->get_param('token'));
        $link = (int) $DB->get_field('opencastvideo_tokens', 'id', ['type' => 'guest']);
        $clip = ['name' => 'a.mp4', 'size' => 1, 'kind' => 'presenter', 'title' => '', 'duration' => 5];
        $upload = \mod_opencastvideo\local\uploads::start($this->activity, $teacher, [
            'title' => 'A', 'presenter' => '', 'seriesid' => '', 'workflow' => '', 'clips' => [$clip],
        ]);
        $cmid = (int) $this->activity->cm->id;
        $video = [$cmid, $event->oceventid];
        $course = (int) $this->course->id;
        return [
            'get_video' => $video,
            'get_transcript' => $video,
            'save_progress' => [...$video, 20, [0, 1]],
            'toggle_moment' => [...$video, 20],
            'answer_poll' => [...$video, $poll, 1],
            'get_notes' => $video,
            'save_note' => [...$video, 0, 25, 'My <note>', true],
            'delete_note' => [$cmid, 0],
            'get_questions' => $video,
            'ask_question' => [...$video, 7, 'Why?'],
            'reply_question' => [...$video, $question, 'Because.'],
            'resolve_question' => [...$video, $question, true],
            'support_question' => [...$video, $question],
            'delete_question' => [...$video, $question, false],
            'save_chapters' => [...$video, [['seconds' => 0, 'title' => 'Start']]],
            'suggest_chapters' => $video,
            'save_poll' => [...$video, 0, 20, 'Clear?', ['Yes', 'No']],
            'delete_poll' => [$cmid, $other],
            'create_guest_link' => [...$video, 'Guest', 3],
            'revoke_guest_link' => [$cmid, $link],
            'start_upload' => [$cmid, 'Title', '', '', '', [$clip]],
            'finish_upload' => [(int) $upload->id],
            'delete_upload' => [$cmid, (int) $upload->id],
            'get_uploads' => [$cmid],
            'request_text' => [...$video, enrichment::SUMMARY, 'en'],
            'save_text' => [$cmid, $text, 'Better text', true],
            'delete_text' => [$cmid, $text],
            'search' => [$course, 'merge'],
            'create_podcast' => [$course],
            'delete_podcast' => [$course],
            'find_sources' => [$course, 'event', ''],
        ];
    }

    /**
     * Calls a service and checks the form of the answer.
     *
     * @param string $name
     * @param array $arguments
     * @return mixed
     */
    private function call(string $name, array $arguments): mixed {
        [$class, $method] = self::services()[$name];
        return external_api::clean_returnvalue(
            call_user_func([$class, $method . '_returns']),
            call_user_func_array([$class, $method], $arguments)
        );
    }

    /**
     * Nobody from outside of the course gets an answer, and learners only from their own services.
     */
    public function test_rights(): void {
        $arguments = $this->arguments();
        $this->assertSameSize(self::services(), $arguments);
        $stranger = $this->getDataGenerator()->create_user();
        foreach ($arguments as $name => $values) {
            $this->setUser($stranger);
            $this->assertNotNull($this->refusal($name, $values), "$name answers a stranger");
            if (!in_array($name, self::LEARNER)) {
                $this->login('ben');
                $this->assertNotNull($this->refusal($name, $values), "$name answers a learner");
            }
        }
        set_coursemodule_visible($this->activity->cm->id, 0);
        foreach (['get_video', 'get_transcript', 'get_questions', 'save_progress', 'get_notes'] as $name) {
            $this->login('ben');
            $this->assertNotNull($this->refusal($name, $arguments[$name]), "$name answers for a hidden activity");
        }
    }

    /**
     * Error of a call.
     *
     * @param string $name
     * @param array $values
     * @return string|null Null if it was allowed
     */
    private function refusal(string $name, array $values): ?string {
        try {
            $this->call($name, $values);
            return null;
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
    }

    /**
     * What a learner does while watching.
     */
    public function test_learner(): void {
        $arguments = $this->arguments();
        $this->login('ben');
        $note = $this->call('save_note', $arguments['save_note']);
        $this->assertSame('My <note>', $note['content']);
        $arguments['delete_note'][1] = $note['id'];
        foreach (self::LEARNER as $name) {
            $this->assertIsArray($this->call($name, $arguments[$name]), $name);
        }
        $video = $this->call('get_video', $arguments['get_video']);
        $this->assertStringContainsString('presentation.mp4', json_encode($video, JSON_UNESCAPED_SLASHES));
        $this->assertStringNotContainsString('secret', json_encode($video));
    }

    /**
     * What a teacher does in the studio.
     */
    public function test_teacher(): void {
        $arguments = $this->arguments();
        $this->login('teacher');
        $names = array_diff(array_keys($arguments), self::LEARNER, ['request_text', 'finish_upload', 'delete_question']);
        foreach ([...$names, 'delete_question'] as $name) {
            $this->assertIsArray($this->call($name, $arguments[$name]), $name);
        }
        $this->assertSame('error_off', $this->refusal('request_text', $arguments['request_text']));
    }

    /**
     * A video of another series cannot be reached through an activity.
     */
    public function test_foreign_video(): void {
        $this->arguments();
        library::refresh_event(fake_opencast::FOREIGN);
        $this->login('teacher');
        $this->assertSame(
            'error_videomissing',
            $this->refusal('get_video', [(int) $this->activity->cm->id, fake_opencast::FOREIGN])
        );
    }
}
