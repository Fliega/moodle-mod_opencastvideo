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

use mod_opencastvideo\ai\factory;
use mod_opencastvideo\ai\prompting_provider;
use mod_opencastvideo\ai\provider_interface;
use mod_opencastvideo\tests\fake_opencast;
use mod_opencastvideo\tests\testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\enrichment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\local\card_exporter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\ai\factory::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\ai\prompting_provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\ai\null_provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\task\write_enrichment::class)]
/**
 * Texts of an AI service are proposals that a teacher releases.
 *
 * @covers     \mod_opencastvideo\local\enrichment
 * @covers     \mod_opencastvideo\local\card_exporter
 * @covers     \mod_opencastvideo\ai\factory
 * @covers     \mod_opencastvideo\ai\prompting_provider
 * @covers     \mod_opencastvideo\ai\null_provider
 * @covers     \mod_opencastvideo\task\write_enrichment
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class enrichment_test extends testcase {
    /**
     * Service that gives fixed answers.
     *
     * @param array $answers Texts, or errors that are thrown
     */
    private function provide(array $answers): void {
        $provider = new class ($answers) extends prompting_provider {
            /**
             * Service with its answers.
             *
             * @param array $answers
             */
            public function __construct(
                /** @var array */
                private array $answers
            ) {
            }

            #[\Override]
            public function is_enabled(): bool {
                return true;
            }

            #[\Override]
            public function get_name(): string {
                return 'test';
            }

            #[\Override]
            protected function complete(string $task, string $material): string {
                $answer = array_shift($this->answers) ?? '';
                return $answer instanceof \Throwable ? throw $answer : $answer;
            }
        };
        \core\di::set(factory::class, new class ($provider) extends factory {
            /**
             * Factory with one service.
             *
             * @param provider_interface $provider
             */
            public function __construct(
                /** @var provider_interface */
                private readonly provider_interface $provider
            ) {
            }

            #[\Override]
            public function get(int $contextid, int $userid): provider_interface {
                return $this->provider;
            }

            #[\Override]
            public function needs_policy(int $userid): bool {
                return false;
            }
        });
    }

    /**
     * Asks for a text and runs the task.
     *
     * @param activity $activity
     * @param string $type
     * @param string $lang
     * @return \stdClass
     */
    private function ask(activity $activity, string $type, string $lang = 'en'): \stdClass {
        global $DB;
        $event = library::get_event(fake_opencast::LECTURE);
        enrichment::request($activity, $event, $type, $lang, $this->login('teacher'));
        ob_start();
        $this->runAdhocTasks('\mod_opencastvideo\task\write_enrichment');
        ob_end_clean();
        return $DB->get_record('opencastvideo_aicache', ['type' => $type, 'lang' => $lang], '*', MUST_EXIST);
    }

    /**
     * A summary is hidden until a teacher releases it.
     */
    public function test_summary(): void {
        $this->provide(["A lecture about sorting.\n- 0:20 Merge sort splits the list\n- 0:40 Use it for long lists"]);
        $activity = $this->activity();
        $row = $this->ask($activity, enrichment::SUMMARY);
        $this->assertSame(enrichment::READY, $row->status);
        $this->assertSame([], enrichment::get($activity->id, fake_opencast::LECTURE));
        $parts = enrichment::parse_summary($row->content);
        $this->assertSame([20, 40], array_column($parts['points'], 'seconds'));
        enrichment::save($activity, (int) $row->id, $row->content, true, (int) $this->people['teacher']->id);
        $this->assertCount(1, enrichment::get($activity->id, fake_opencast::LECTURE));
        $this->expectException(\required_capability_exception::class);
        enrichment::delete($activity, (int) $row->id, $this->login('anna'));
    }

    /**
     * Flashcards can be exported for Anki and for the question bank.
     */
    public function test_cards(): void {
        $this->provide(["Q: What does merge sort do?\nA: It splits & joins\n\nQ: How many steps?\nA: n log n <fast>"]);
        $activity = $this->activity();
        $row = $this->ask($activity, enrichment::CARDS);
        $cards = enrichment::parse_cards($row->content);
        $this->assertCount(2, $cards);
        $exporter = new card_exporter($activity, (int) $row->id);
        $this->assertStringContainsString("What does merge sort do?\tIt splits & joins", $exporter->anki());
        $xml = simplexml_load_string($exporter->xml());
        $this->assertGreaterThanOrEqual(2, count($xml->question));
    }

    /**
     * An empty answer is a failure, not an empty text.
     */
    public function test_failure(): void {
        $this->provide(['']);
        $row = $this->ask($this->activity(), enrichment::SUMMARY);
        $this->assertSame(enrichment::FAILED, $row->status);
    }

    /**
     * One person cannot keep the service busy.
     */
    public function test_limit(): void {
        $this->provide([]);
        $activity = $this->activity();
        $event = library::get_event(fake_opencast::LECTURE);
        $teacher = $this->login('teacher');
        for ($i = 0; $i < 40; $i++) {
            enrichment::request($activity, $event, enrichment::SUMMARY, 'en', $teacher);
        }
        $this->expectExceptionMessage(get_string('error_toomany', 'mod_opencastvideo'));
        enrichment::request($activity, $event, enrichment::SUMMARY, 'en', $teacher);
    }

    /**
     * Without a service nothing is offered, and nothing can be asked for.
     */
    public function test_off(): void {
        $activity = $this->activity();
        $this->assertFalse((new factory())->get($activity->context->id, 2)->is_enabled());
        $this->expectException(\moodle_exception::class);
        $this->ask($activity, enrichment::SUMMARY);
    }

    /**
     * An error in the code, or a right that is gone, ends the text. Else the page would wait for it for ever.
     */
    public function test_unexpected_error(): void {
        $activity = $this->activity();
        $this->provide([new \TypeError('Bad type in /var/www/provider.php')]);
        $row = $this->ask($activity, enrichment::SUMMARY);
        $this->assertSame([enrichment::FAILED, get_string('error_aianswer', 'mod_opencastvideo')], [$row->status, $row->error]);
        $this->provide(['A summary']);
        $event = library::get_event(fake_opencast::LECTURE);
        enrichment::request($activity, $event, enrichment::SUMMARY, 'en', $this->login('teacher'));
        role_unassign_all(['userid' => $this->people['teacher']->id]);
        ob_start();
        $this->runAdhocTasks('\mod_opencastvideo\task\write_enrichment');
        ob_end_clean();
        $row = array_values(enrichment::get($activity->id, $event->oceventid, false))[0];
        $this->assertSame([enrichment::FAILED, ''], [$row->status, (string) $row->content]);
    }
}
