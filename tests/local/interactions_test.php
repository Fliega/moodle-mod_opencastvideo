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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\interactions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\groups::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\notes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\note_exporter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\notifier::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\chapters::class)]
/**
 * Questions, polls, key moments and notes, with the rights that belong to them.
 *
 * @covers     \mod_opencastvideo\local\interactions
 * @covers     \mod_opencastvideo\local\groups
 * @covers     \mod_opencastvideo\local\notes
 * @covers     \mod_opencastvideo\local\note_exporter
 * @covers     \mod_opencastvideo\local\notifier
 * @covers     \mod_opencastvideo\local\chapters
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class interactions_test extends testcase {
    /** @var activity */
    private activity $activity;
    /** @var \stdClass */
    private \stdClass $event;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->activity = $this->activity();
        $this->event = library::get_event(fake_opencast::LECTURE);
    }

    /**
     * Service for a person who is logged in.
     *
     * @param string $name
     * @return interactions
     */
    private function as(string $name): interactions {
        return new interactions($this->activity, $this->login($name));
    }

    /**
     * Teachers hear about a question, and the author hears about the answer.
     */
    public function test_question_and_answer(): void {
        $sink = $this->redirectMessages();
        $events = $this->redirectEvents();
        $question = $this->as('anna')->ask($this->event, 500, "What if n<5 & m>2?\0");
        $this->assertSame([60, 'What if n<5 & m>2?'], [(int) $question->seconds, $question->content]);
        $this->assertEqualsCanonicalizing(
            [$this->people['teacher']->id, $this->people['tutor']->id],
            array_column($sink->get_messages(), 'useridto')
        );
        $this->assertStringContainsString('n&lt;5 &amp; m', $sink->get_messages()[0]->fullmessagehtml);
        $sink->clear();
        $this->as('tutor')->reply((int) $question->id, 'Then it is easy.');
        $this->assertSame([$this->people['anna']->id], array_column($sink->get_messages(), 'useridto'));
        $list = $this->as('ben')->questions($this->event->oceventid);
        $this->assertCount(1, $list[0]['replies']);
        $names = array_map(static fn(\core\event\base $event): string => $event->eventname, $events->get_events());
        $this->assertContains('\mod_opencastvideo\event\question_asked', $names);
        $this->assertContains('\mod_opencastvideo\event\question_answered', $names);
    }

    /**
     * Support counts once and never for the own question.
     */
    public function test_support(): void {
        $id = (int) $this->as('anna')->ask($this->event, 5, 'Why?')->id;
        $this->assertTrue($this->as('ben')->toggle_support($id));
        $this->assertSame(1, $this->as('ben')->questions($this->event->oceventid)[0]['votes']);
        $this->assertFalse($this->as('ben')->toggle_support($id));
        $this->expectException(\moodle_exception::class);
        $this->as('anna')->toggle_support($id);
    }

    /**
     * People without a common group do not see each other.
     */
    public function test_separate_groups(): void {
        $question = $this->as('anna')->ask($this->event, 5, 'Why?');
        $this->activity = $this->activity(['groupmode' => SEPARATEGROUPS]);
        $question = $this->as('anna')->ask($this->event, 5, 'Why?');
        $this->assertSame([], $this->as('ben')->questions($this->event->oceventid));
        $this->assertCount(1, $this->as('teacher')->questions($this->event->oceventid));
        $this->expectException(\required_capability_exception::class);
        $this->as('ben')->reply((int) $question->id, 'I should not see this.');
    }

    /**
     * Replies, counts and messages stay inside of the groups too.
     */
    public function test_separate_groups_of_replies_and_counts(): void {
        $this->activity = $this->activity(['groupmode' => SEPARATEGROUPS]);
        $question = $this->as('teacher')->ask($this->event, 5, 'Who has an example?');
        $reply = $this->as('anna')->reply((int) $question->id, 'I have one.');
        $this->assertSame([], $this->as('ben')->questions($this->event->oceventid)[0]['replies']);
        $this->assertCount(1, $this->as('anna')->questions($this->event->oceventid)[0]['replies']);
        $this->assertCount(1, $this->as('teacher')->questions($this->event->oceventid)[0]['replies']);
        $poll = (int) $this->as('teacher')->save_poll($this->event, 0, 20, 'Clear?', ['Yes', 'No'])->id;
        $this->as('anna')->answer_poll($poll, 0);
        $this->as('ben')->answer_poll($poll, 1);
        $this->assertSame([0, 1], $this->as('ben')->polls($this->event->oceventid)[0]['counts']);
        $this->assertSame([1, 1], $this->as('teacher')->polls($this->event->oceventid)[0]['counts']);
        $this->as('anna')->toggle_moment($this->event, 12);
        $this->assertSame([], $this->as('ben')->moments($this->event));
        $this->assertCount(1, $this->as('teacher')->moments($this->event));
        $this->expectException(\required_capability_exception::class);
        $this->as('ben')->one((int) $reply->id, interactions::REPLY);
    }

    /**
     * Questions that are switched off cannot be read or changed by the web service either.
     */
    public function test_questions_off(): void {
        global $DB;
        $id = (int) $this->as('anna')->ask($this->event, 5, 'Why?')->id;
        $DB->set_field('opencastvideo', 'enableqa', 0, ['id' => $this->activity->id]);
        $this->activity = activity::from_id($this->activity->id);
        $this->assertSame([], $this->as('ben')->questions($this->event->oceventid));
        $calls = ['toggle_support' => [$id], 'resolve' => [$id, true], 'delete' => [$id, interactions::QUESTION]];
        foreach ($calls as $method => $arguments) {
            try {
                $this->as('teacher')->$method(...$arguments);
                $this->fail("$method must not be possible");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_off', $e->errorcode);
            }
        }
    }

    /**
     * Somebody whose enrolment is suspended hears nothing any more.
     */
    public function test_no_message_without_access(): void {
        global $DB;
        $question = $this->as('anna')->ask($this->event, 5, 'Why?');
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->people['anna']->id]);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->people['tutor']->id]);
        $sink = $this->redirectMessages();
        $this->as('teacher')->reply((int) $question->id, 'Because.');
        $this->assertCount(0, $sink->get_messages());
        $this->as('ben')->ask($this->event, 6, 'And now?');
        $this->assertSame([$this->people['teacher']->id], array_column($sink->get_messages(), 'useridto'));
    }

    /**
     * Only the author or a teacher closes and deletes.
     */
    public function test_rights(): void {
        $id = (int) $this->as('anna')->ask($this->event, 5, 'Why?')->id;
        foreach (['resolve' => [$id, true], 'delete' => [$id, interactions::QUESTION]] as $method => $arguments) {
            try {
                $this->as('ben')->$method(...$arguments);
                $this->fail("$method must not be possible");
            } catch (\required_capability_exception $e) {
                $this->assertStringContainsString('nopermission', $e->errorcode);
            }
        }
        $this->as('anna')->resolve($id, true);
        $this->as('teacher')->delete($id, interactions::QUESTION);
        $this->assertSame([], $this->as('anna')->questions($this->event->oceventid));
        // A question of another activity cannot be reached through this one.
        $other = $this->activity();
        $foreign = (new interactions($other, $this->login('anna')))->ask($this->event, 5, 'Else?');
        $this->expectException(\dml_missing_record_exception::class);
        $this->as('teacher')->delete((int) $foreign->id, interactions::QUESTION);
    }

    /**
     * Nobody can flood the list.
     */
    public function test_limit(): void {
        $anna = $this->as('anna');
        for ($i = 0; $i < 30; $i++) {
            $anna->ask($this->event, $i, "Question $i");
        }
        $this->expectException(\moodle_exception::class);
        $anna->ask($this->event, 1, 'One more');
    }

    /**
     * Learners see the result of a poll after their own answer.
     */
    public function test_polls(): void {
        $poll = $this->as('teacher')->save_poll($this->event, 0, 20, 'Clear?', ['Yes', ' ', 'No', 'No']);
        $id = (int) $poll->id;
        $this->assertSame('["Yes","No"]', $poll->options);
        $this->assertNull($this->as('anna')->polls($this->event->oceventid)[0]['counts']);
        $this->as('anna')->answer_poll($id, 1);
        $this->as('anna')->answer_poll($id, 0);
        $this->assertSame([1, 0], $this->as('anna')->polls($this->event->oceventid)[0]['counts']);
        $this->assertNull($this->as('ben')->polls($this->event->oceventid)[0]['counts']);
        // A new wording keeps the answers, other choices do not.
        $this->as('teacher')->save_poll($this->event, $id, 25, 'Clear now?', ['Yes', 'No']);
        $this->assertSame([1, 0], $this->as('teacher')->polls($this->event->oceventid)[0]['counts']);
        $this->as('teacher')->save_poll($this->event, $id, 25, 'Clear now?', ['Yes', 'No', 'Partly']);
        $this->assertSame([0, 0, 0], $this->as('teacher')->polls($this->event->oceventid)[0]['counts']);
        $this->expectException(\invalid_parameter_exception::class);
        $this->as('anna')->answer_poll($id, 7);
    }

    /**
     * Key moments of several people are one mark with a count.
     */
    public function test_moments(): void {
        $this->assertTrue($this->as('anna')->toggle_moment($this->event, 12));
        $this->assertTrue($this->as('ben')->toggle_moment($this->event, 21));
        $this->assertSame([['seconds' => 10, 'votes' => 2, 'own' => true]], $this->as('ben')->moments($this->event));
        $this->assertFalse($this->as('ben')->toggle_moment($this->event, 25));
        $this->assertSame([['seconds' => 10, 'votes' => 1, 'own' => false]], $this->as('ben')->moments($this->event));
    }

    /**
     * Notes are private, hold the slide and can be taken along.
     */
    public function test_notes(): void {
        $notes = new notes($this->activity, $this->login('anna'));
        $note = $notes->add($this->event, 25, 'Remember <b> & "this"', true);
        $this->assertSame('image/jpeg', $notes->image($note)->get_mimetype());
        $this->assertStringContainsString('/note/', $notes->image_url($note));
        $other = new notes($this->activity, $this->login('teacher'));
        $this->assertSame([], $other->get());
        try {
            $other->update((int) $note->id, 'changed');
            $this->fail('A note of somebody else must not be changed');
        } catch (\dml_missing_record_exception) {
            $this->assertCount(1, $notes->get());
        }
        $exporter = new note_exporter($this->activity, (int) $this->people['anna']->id);
        [$text, $files] = $exporter->markdown();
        $this->assertStringContainsString('[0:25]', $text);
        $this->assertCount(1, $files);
        $this->login('anna');
        $this->assertStringStartsWith('%PDF', $exporter->pdf());
        $notes->delete((int) $note->id);
        $this->assertNull($notes->image($note));
    }

    /**
     * Chapters are sorted and stay inside of the video. Slides give a proposal.
     */
    public function test_chapters(): void {
        chapters::save($this->activity->id, $this->event, [
            ['seconds' => 40, 'title' => 'End'],
            ['seconds' => 0, 'title' => ' Start <1> '],
        ]);
        $list = chapters::get($this->activity->id, $this->event->oceventid);
        $this->assertSame(['Start <1>', 'End'], array_column($list, 'title'));
        index::ensure($this->event);
        $this->assertContains('Merge sort', array_column(chapters::suggest($this->event), 'title'));
    }
}
