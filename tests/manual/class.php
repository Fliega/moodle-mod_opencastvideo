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

/**
 * Fills a course with a class at work, for the trial in docs/TEST_PLAN.md. For test sites only.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/group/lib.php');

use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\segments;

[$options] = cli_get_params(['course' => '', 'learners' => 300, 'groups' => 6, 'help' => false], ['h' => 'help']);
if ($options['help'] || $options['course'] === '') {
    cli_writeln('php mod/opencastvideo/tests/manual/class.php --course=SHORTNAME [--learners=300] [--groups=6]');
    exit(0);
}
if (!debugging('', DEBUG_DEVELOPER)) {
    cli_error('This script creates invented people. It runs only on sites with developer debugging.');
}

$names = [
    ['Mia', 'Müller'], ['Jonas', 'Rossi'], ['Aylin', 'Çelik'], ['Chloé', 'Dubois'], ['Łukasz', 'Kowalski'], ['Tariq', 'Haddad'],
    ['<b>Ann</b>', 'A & B'], ['Søren', 'Larsen'], ['Kwame', 'Mensah'], ['Priya', 'Sharma'], ['Yuki', 'Tanaka'], ['Diego', 'García'],
    ['Nadia', "O'Brien"], ['Felix', 'Weber'], ['Hanna', 'Novák'], ['Minh', 'Nguyen'], ['=1+1', 'Formula'],
];
$texts = [
    'Why do we look at the previous row and not at the current one?', 'Is <the greedy way> wrong for fractions & whole items?',
    'What happens if two items have the same weight?', 'Could you show an example with p<0.05 & W = 0?',
    'Does this work with negative values?', 'Is this part of the exam?',
];

$CFG->noemailever = true;
mt_srand(7);
\core\session\manager::set_user(get_admin());
$course = $DB->get_record('course', ['shortname' => $options['course']], '*', MUST_EXIST);
$generator = new testing_data_generator();

$groups = [];
for ($i = 0; $i < (int) $options['groups']; $i++) {
    $name = 'Group ' . chr(65 + $i);
    $groups[] = groups_get_group_by_name($course->id, $name)
        ?: groups_create_group((object) ['courseid' => $course->id, 'name' => $name]);
}

$learners = [];
for ($i = 1; $i <= (int) $options['learners']; $i++) {
    [$first, $last] = $names[$i % count($names)];
    $user = $DB->get_record('user', ['username' => "learner$i"]) ?: $generator->create_user([
        'username' => "learner$i", 'firstname' => $first, 'lastname' => $last, 'email' => "learner$i@example.com",
    ]);
    $generator->enrol_user($user->id, $course->id, 'student');
    if ($groups) {
        groups_add_member($groups[$i % count($groups)], $user->id);
    }
    $learners[] = (int) $user->id;
}
cli_writeln(count($learners) . ' learners');

$now = time();
foreach (get_fast_modinfo($course)->get_instances_of('opencastvideo') as $cm) {
    $activity = activity::from_cmid((int) $cm->id);
    if ($activity->record->displaymode !== 'single' || !$activity->record->oceventid) {
        continue;
    }
    library::episode($activity->record->oceventid, true);
    $event = library::get_event($activity->record->oceventid);
    $pieces = $event ? segments::size((int) $event->duration) : 0;
    if (!$pieces) {
        cli_writeln("$cm->name: the video is not ready");
        continue;
    }
    $common = ['opencastvideoid' => $activity->id, 'oceventid' => $event->oceventid];
    $DB->delete_records('opencastvideo_analytics', $common);

    // Most start, two thirds of them reach the end, and a few parts are played again and again.
    $hot = array_map(static fn(float $part): int => (int) ($pieces * $part), [0.3, 0.55, 0.56, 0.57]);
    $rows = [];
    foreach ($learners as $userid) {
        if (mt_rand(1, 100) > 86) {
            continue;
        }
        $end = mt_rand(1, 100) <= 62 ? $pieces : max(1, (int) ($pieces * mt_rand(5, 95) / 100));
        $watched = new segments('', (int) $event->duration);
        for ($piece = 0; $piece < $end; $piece++) {
            $times = mt_rand(1, 100) > 96 ? 0 : 1 + (in_array($piece, $hot) ? mt_rand(0, 3) : (int) (mt_rand(1, 100) > 88));
            for ($i = 0; $i < $times; $i++) {
                $watched->add([$piece]);
            }
        }
        $time = $now - mt_rand(HOURSECS, 12 * DAYSECS);
        $rows[] = $common + [
            'userid' => $userid, 'lastposition' => min($end * segments::LENGTH, (int) $event->duration),
            'percentwatched' => $watched->percent(), 'segments' => (string) $watched,
            'timecreated' => $time - HOURSECS, 'timemodified' => $time,
        ];
    }
    $DB->insert_records('opencastvideo_analytics', $rows);

    // Questions with votes, more of them for longer videos.
    $questions = max(6, min(60, intdiv((int) $event->duration, 30)));
    for ($i = 0; $i < $questions; $i++) {
        $time = $now - mt_rand(HOURSECS, 9 * DAYSECS);
        $id = $DB->insert_record('opencastvideo_interactions', $common + [
            'userid' => $learners[array_rand($learners)], 'parentid' => 0, 'type' => interactions::QUESTION,
            'seconds' => mt_rand(0, (int) $event->duration - 1), 'content' => $texts[$i % count($texts)],
            'resolved' => (int) ($i % 3 === 0), 'timecreated' => $time, 'timemodified' => $time,
        ]);
        $votes = [];
        foreach ((array) array_rand($learners, min(count($learners), mt_rand(2, 25))) as $key) {
            $votes[] = ['interactionid' => $id, 'userid' => $learners[$key], 'choice' => 0, 'timecreated' => $time];
        }
        $DB->insert_records('opencastvideo_votes', $votes);
    }

    // Every fourth learner marks a moment, mostly at the same places.
    $marks = [];
    foreach ($learners as $i => $userid) {
        if ($i % 4 === 0) {
            $piece = mt_rand(1, 100) < 65 ? $hot[array_rand($hot)] : mt_rand(0, $pieces - 1);
            $second = $piece * segments::LENGTH;
            $marks[] = $common + [
                'userid' => $userid, 'parentid' => 0, 'type' => interactions::MOMENT,
                'seconds' => $second - $second % interactions::MOMENT_LENGTH, 'content' => null, 'resolved' => 0,
                'timecreated' => $now, 'timemodified' => $now,
            ];
        }
    }
    $DB->insert_records('opencastvideo_interactions', $marks);

    // One poll with answers of two thirds.
    $poll = (new interactions($activity, (int) $USER->id))->save_poll(
        $event,
        0,
        (int) ($event->duration * 0.6),
        'Is the recurrence clear?',
        ['Clear', 'Mostly clear', 'I need another example']
    );
    $votes = [];
    foreach ($learners as $i => $userid) {
        if ($i % 3) {
            $votes[] = ['interactionid' => $poll->id, 'userid' => $userid, 'choice' => mt_rand(0, 2), 'timecreated' => $now];
        }
    }
    $DB->insert_records('opencastvideo_votes', $votes);
    cli_writeln("$cm->name: " . count($rows) . " watched, $questions questions, " . count($marks) . ' marks');
}
