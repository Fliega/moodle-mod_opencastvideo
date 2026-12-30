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

namespace mod_opencastvideo\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_opencastvideo\local\access;
use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\notes;
use mod_opencastvideo\local\progress;
use mod_opencastvideo\local\tokens;
use mod_opencastvideo\tests\fake_opencast;
use mod_opencastvideo\tests\testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\privacy\provider::class)]
/**
 * Data of a person can be found, exported and deleted, and the material of the course stays.
 *
 * @covers     \mod_opencastvideo\privacy\provider
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends testcase {
    /** @var activity */
    private activity $activity;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        set_config('podcasts', 1, 'mod_opencastvideo');
        $this->activity = $this->activity();
        $event = library::get_event(fake_opencast::LECTURE);
        $teacher = $this->login('teacher');
        $poll = (new interactions($this->activity, $teacher))->save_poll($event, 0, 5, 'Clear?', ['Yes', 'No']);
        access::remember_series((int) $this->course->id, fake_opencast::SERIES, 'Algorithms', $teacher);
        foreach (['anna', 'ben'] as $name) {
            $id = $this->login($name);
            $posts = new interactions($this->activity, $id);
            $posts->ask($event, 5, "Question of $name");
            $posts->answer_poll((int) $poll->id, 0);
            $posts->toggle_moment($event, 30);
            (new notes($this->activity, $id))->add($event, 25, "Note of $name", true);
            (new progress($this->activity, $id))->report($event, 20, [0, 1]);
            tokens::create_podcast((int) $this->course->id, $id);
        }
        $question = $this->question('anna');
        (new interactions($this->activity, $teacher))->reply((int) $question->id, 'An answer');
    }

    /**
     * Question of a person.
     *
     * @param string $name
     * @return \stdClass|false
     */
    private function question(string $name): \stdClass|false {
        global $DB;
        return $DB->get_record('opencastvideo_interactions', ['type' => 'question', 'userid' => $this->people[$name]->id]);
    }

    /**
     * Number of rows of a person in all tables.
     *
     * @param string $name
     * @return int
     */
    private function count_rows(string $name): int {
        global $DB;
        $count = 0;
        foreach (['analytics', 'notes', 'interactions', 'votes', 'tokens', 'uploads', 'series'] as $table) {
            $count += $DB->count_records("opencastvideo_$table", ['userid' => $this->people[$name]->id]);
        }
        return $count;
    }

    /**
     * All tables with people are described, and every text exists.
     */
    public function test_metadata(): void {
        global $DB;
        $names = [];
        foreach (provider::get_metadata(new collection('mod_opencastvideo'))->get_collection() as $item) {
            $names[] = $item->get_name();
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'mod_opencastvideo'), $item->get_summary());
            foreach ($item->get_privacy_fields() ?? [] as $text) {
                $this->assertTrue(get_string_manager()->string_exists($text, 'mod_opencastvideo'), $text);
            }
        }
        foreach ($DB->get_tables() as $table) {
            $columns = str_starts_with($table, 'opencastvideo') ? $DB->get_columns($table) : [];
            if (isset($columns['userid']) || isset($columns['usermodified'])) {
                $this->assertContains($table, $names);
            }
        }
    }

    /**
     * Contexts and people are found.
     */
    public function test_find(): void {
        $anna = (int) $this->people['anna']->id;
        $course = \core\context\course::instance($this->course->id);
        $this->assertEqualsCanonicalizing(
            [$this->activity->context->id, $course->id],
            array_map('intval', provider::get_contexts_for_userid($anna)->get_contextids())
        );
        $this->assertCount(0, provider::get_contexts_for_userid((int) $this->people['tutor']->id));
        $list = new userlist($this->activity->context, 'mod_opencastvideo');
        provider::get_users_in_context($list);
        $expected = [$anna, (int) $this->people['ben']->id, (int) $this->people['teacher']->id];
        $this->assertEqualsCanonicalizing($expected, array_map('intval', $list->get_userids()));
    }

    /**
     * The export has the own texts, the slide of the note, and nothing of others.
     */
    public function test_export(): void {
        $anna = $this->people['anna'];
        $contexts = [$this->activity->context->id, \core\context\course::instance($this->course->id)->id];
        provider::export_user_data(new approved_contextlist($anna, 'mod_opencastvideo', $contexts));
        $writer = writer::with_context($this->activity->context);
        $name = get_string('pluginname', 'mod_opencastvideo');
        $all = '';
        foreach (['notes', 'interactions', 'votes', 'analytics'] as $table) {
            $data = $writer->get_data([$name, get_string("privacy:opencastvideo_$table", 'mod_opencastvideo')]);
            $this->assertNotEmpty($data->entries, $table);
            $all .= json_encode($data);
        }
        $this->assertStringContainsString('Note of anna', $all);
        $this->assertStringContainsString('Question of anna', $all);
        $this->assertStringNotContainsString('of ben', $all);
        $this->assertNotEmpty($writer->get_files([$name, get_string('privacy:opencastvideo_notes', 'mod_opencastvideo')]));
        $course = writer::with_context(\core\context\course::instance($this->course->id));
        $token = $course->get_data([$name, get_string('privacy:opencastvideo_tokens', 'mod_opencastvideo')]);
        $this->assertCount(1, $token->entries);
        $this->assertObjectNotHasProperty('tokenhash', $token->entries[0]);
    }

    /**
     * One person goes, the others and the material stay.
     */
    public function test_delete_one(): void {
        global $DB;
        $before = $this->count_rows('ben');
        $contexts = [$this->activity->context->id, \core\context\course::instance($this->course->id)->id];
        $question = $this->question('anna');
        provider::delete_data_for_user(new approved_contextlist($this->people['anna'], 'mod_opencastvideo', $contexts));
        $this->assertSame(0, $this->count_rows('anna'));
        $this->assertSame($before, $this->count_rows('ben'));
        $row = $DB->get_record('opencastvideo_interactions', ['id' => $question->id]);
        $this->assertSame(get_string('question_deleted', 'mod_opencastvideo'), $row->content);
        $this->login('ben');
        $list = (new interactions($this->activity, (int) $this->people['ben']->id))->questions(fake_opencast::LECTURE);
        $this->assertCount(1, $list[0]['replies']);
    }

    /**
     * Several people, then everybody. The poll and the series stay without a name.
     */
    public function test_delete_all(): void {
        global $DB;
        $ids = [(int) $this->people['anna']->id, (int) $this->people['ben']->id];
        provider::delete_data_for_users(new approved_userlist($this->activity->context, 'mod_opencastvideo', $ids));
        foreach (['notes', 'analytics', 'votes'] as $table) {
            $this->assertSame(0, $DB->count_records("opencastvideo_$table"));
        }
        $files = get_file_storage()->get_area_files($this->activity->context->id, 'mod_opencastvideo', notes::FILEAREA);
        $this->assertSame([], $files);
        provider::delete_data_for_all_users_in_context($this->activity->context);
        provider::delete_data_for_all_users_in_context(\core\context\course::instance($this->course->id));
        $this->assertSame(0, $this->count_rows('teacher'));
        $this->assertSame(1, $DB->count_records('opencastvideo_interactions', ['type' => 'poll', 'userid' => 0]));
        $this->assertSame(1, $DB->count_records('opencastvideo_series', ['course' => $this->course->id, 'userid' => 0]));
        $this->assertSame(0, $DB->count_records('opencastvideo_tokens'));
    }
}
