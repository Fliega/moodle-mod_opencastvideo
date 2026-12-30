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

/**
 * Questions, replies, polls and key moments at a time of a video.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class interactions {
    /** Question of a learner or a teacher. */
    public const QUESTION = 'question';
    /** Reply to a question. */
    public const REPLY = 'reply';
    /** Short poll that a teacher has placed. */
    public const POLL = 'poll';
    /** Moment that somebody finds important. */
    public const MOMENT = 'moment';

    /** Longest text. */
    public const MAX_TEXT = 3000;
    /** Most questions and replies of one person in one hour. */
    private const MAX_PER_HOUR = 30;
    /** Most answers of a poll. */
    public const MAX_OPTIONS = 6;
    /** Most polls in one video. */
    private const MAX_POLLS = 30;
    /** Seconds in which marks count as the same key moment. */
    public const MOMENT_LENGTH = 30;

    /** @var bool[] Whether texts of a person are shown, by the id of the person */
    private array $authors = [];

    /**
     * Interactions as one person sees them.
     *
     * @param activity $activity
     * @param int $userid
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var int */
        private readonly int $userid
    ) {
    }

    /**
     * Adds a row.
     *
     * @param \stdClass $event Row of the video
     * @param string $type
     * @param int $seconds
     * @param array $fields
     * @return \stdClass
     */
    private function insert(\stdClass $event, string $type, int $seconds, array $fields = []): \stdClass {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $row = $fields + [
            'opencastvideoid' => $this->activity->id,
            'userid' => $this->userid,
            'oceventid' => $event->oceventid,
            'type' => $type,
            'seconds' => max(0, min((int) $event->duration, $seconds)),
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $id = $DB->insert_record('opencastvideo_interactions', $row);
        return $DB->get_record('opencastvideo_interactions', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * A row of this activity that the person may see.
     *
     * @param int $id
     * @param string $type
     * @return \stdClass
     */
    public function one(int $id, string $type): \stdClass {
        global $DB;
        $where = ['id' => $id, 'opencastvideoid' => $this->activity->id, 'type' => $type];
        $row = $DB->get_record('opencastvideo_interactions', $where, '*', MUST_EXIST);
        $first = $type === self::REPLY ? $this->one((int) $row->parentid, self::QUESTION) : $row;
        if (
            in_array($type, [self::QUESTION, self::REPLY], true)
            && !($this->can_see_author((int) $row->userid) && $this->can_see_author((int) $first->userid))
        ) {
            throw new \required_capability_exception(
                $this->activity->context,
                'moodle/site:accessallgroups',
                'nopermissions',
                ''
            );
        }
        return $row;
    }

    /**
     * Whether questions and replies of somebody are shown: everybody without separate groups, else the own groups and the teachers.
     *
     * @param int $authorid
     * @return bool
     */
    private function can_see_author(int $authorid): bool {
        return $this->authors[$authorid] ??= groups::can_see($this->activity, $this->userid, $authorid)
            || has_capability('moodle/site:accessallgroups', $this->activity->context, $authorid, false);
    }

    /**
     * Stops everything around questions if the teacher has switched them off.
     */
    private function require_questions(): void {
        if (!$this->activity->record->enableqa) {
            throw new \moodle_exception('error_off', 'mod_opencastvideo');
        }
    }

    /**
     * Cleans a text and makes sure that there is one.
     *
     * @param string $text
     * @param int $length
     * @return string
     */
    private static function text(string $text, int $length = self::MAX_TEXT): string {
        $text = notes::clean($text, $length);
        if ($text === '') {
            throw new \moodle_exception('error_emptytext', 'mod_opencastvideo');
        }
        return $text;
    }

    /**
     * Stops somebody who sends far too many texts.
     */
    private function check_rate(): void {
        global $DB;
        $since = \core\di::get(\core\clock::class)->time() - HOURSECS;
        $count = $DB->count_records_select(
            'opencastvideo_interactions',
            'opencastvideoid = ? AND userid = ? AND timecreated > ? AND type IN (?, ?)',
            [$this->activity->id, $this->userid, $since, self::QUESTION, self::REPLY]
        );
        if ($count >= self::MAX_PER_HOUR) {
            throw new \moodle_exception('error_toomany', 'mod_opencastvideo');
        }
    }

    /**
     * Asks a question.
     *
     * @param \stdClass $event
     * @param int $seconds
     * @param string $text
     * @return \stdClass
     */
    public function ask(\stdClass $event, int $seconds, string $text): \stdClass {
        $this->activity->require('participate', $this->userid);
        $this->require_questions();
        $text = self::text($text);
        $this->check_rate();
        $row = $this->insert($event, self::QUESTION, $seconds, ['content' => $text]);
        \mod_opencastvideo\event\question_asked::log($this->activity, $row);
        notifier::question($this->activity, $event, $row);
        return $row;
    }

    /**
     * Replies to a question.
     *
     * @param int $questionid
     * @param string $text
     * @return \stdClass
     */
    public function reply(int $questionid, string $text): \stdClass {
        $this->activity->require('participate', $this->userid);
        $this->require_questions();
        $question = $this->one($questionid, self::QUESTION);
        $text = self::text($text);
        $this->check_rate();
        $event = library::event_of($this->activity, $question->oceventid)
            ?? throw new \moodle_exception('error_videomissing', 'mod_opencastvideo');
        $fields = ['content' => $text, 'parentid' => $question->id];
        $row = $this->insert($event, self::REPLY, (int) $question->seconds, $fields);
        \mod_opencastvideo\event\question_answered::log($this->activity, $row);
        notifier::reply($this->activity, $event, $question, $row);
        return $row;
    }

    /**
     * Marks a question as answered or as open. The person who asked and the teachers may do that.
     *
     * @param int $questionid
     * @param bool $resolved
     */
    public function resolve(int $questionid, bool $resolved): void {
        global $DB;
        $this->require_questions();
        $question = $this->one($questionid, self::QUESTION);
        if ((int) $question->userid !== $this->userid) {
            $this->activity->require('answer', $this->userid);
        }
        $DB->set_field('opencastvideo_interactions', 'resolved', (int) $resolved, ['id' => $question->id]);
    }

    /**
     * Deletes a question with its replies, or one reply.
     *
     * @param int $id
     * @param string $type
     */
    public function delete(int $id, string $type): void {
        global $DB;
        $this->require_questions();
        $row = $this->one($id, $type);
        if ((int) $row->userid !== $this->userid) {
            $this->activity->require('answer', $this->userid);
        } else if ($type === self::QUESTION && !$this->activity->can('answer', $this->userid)) {
            // The replies of others must not disappear with the own question.
            if ($DB->record_exists('opencastvideo_interactions', ['parentid' => $row->id])) {
                throw new \moodle_exception('error_hasreplies', 'mod_opencastvideo');
            }
        }
        $this->remove($row);
    }

    /**
     * Deletes a row with its replies and votes.
     *
     * @param \stdClass $row
     */
    private function remove(\stdClass $row): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('opencastvideo_votes', ['interactionid' => $row->id]);
        $DB->delete_records('opencastvideo_interactions', ['parentid' => $row->id]);
        $DB->delete_records('opencastvideo_interactions', ['id' => $row->id]);
        $transaction->allow_commit();
    }

    /**
     * Supports a question of somebody else, or takes the support back.
     *
     * @param int $questionid
     * @return bool Whether it is supported now
     */
    public function toggle_support(int $questionid): bool {
        global $DB;
        $this->activity->require('participate', $this->userid);
        $this->require_questions();
        $question = $this->one($questionid, self::QUESTION);
        $own = ['interactionid' => $question->id, 'userid' => $this->userid];
        if ($DB->record_exists('opencastvideo_votes', $own)) {
            $DB->delete_records('opencastvideo_votes', $own);
            return false;
        }
        if ((int) $question->userid === $this->userid) {
            throw new \moodle_exception('error_ownquestion', 'mod_opencastvideo');
        }
        $this->store_vote((int) $question->id, 1);
        return true;
    }

    /**
     * Stores a vote. A second one replaces the first.
     *
     * @param int $id
     * @param int $choice
     */
    private function store_vote(int $id, int $choice): void {
        global $DB;
        $own = ['interactionid' => $id, 'userid' => $this->userid];
        $now = \core\di::get(\core\clock::class)->time();
        if (!$DB->record_exists('opencastvideo_votes', $own)) {
            try {
                $DB->insert_record('opencastvideo_votes', $own + ['choice' => $choice, 'timecreated' => $now]);
                return;
            } catch (\dml_write_exception $e) {
                // A double click has stored it at the same moment.
                if (!$DB->record_exists('opencastvideo_votes', $own)) {
                    throw $e;
                }
            }
        }
        $DB->set_field('opencastvideo_votes', 'choice', $choice, $own);
    }

    /**
     * Questions of a video with their replies.
     *
     * @param string $eventid
     * @return array[] With row, replies, votes and supported
     */
    public function questions(string $eventid): array {
        global $DB;
        if (!$this->activity->record->enableqa) {
            return [];
        }
        $where = ['opencastvideoid' => $this->activity->id, 'oceventid' => $eventid];
        $rows = $DB->get_records('opencastvideo_interactions', $where + ['type' => self::QUESTION], 'seconds, id', '*', 0, 1000);
        $rows = array_filter($rows, fn(\stdClass $row): bool => $this->can_see_author((int) $row->userid));
        if (!$rows) {
            return [];
        }
        $votes = $this->votes(array_keys($rows));
        $list = [];
        foreach ($rows as $row) {
            $list[$row->id] = [
                'row' => $row,
                'replies' => [],
                'votes' => $votes[$row->id][1] ?? 0,
                'supported' => isset($votes['own'][$row->id]),
            ];
        }
        $replies = $DB->get_records(
            'opencastvideo_interactions',
            $where + ['type' => self::REPLY],
            'timecreated, id',
            '*',
            0,
            5000
        );
        foreach ($replies as $reply) {
            if (isset($list[$reply->parentid]) && $this->can_see_author((int) $reply->userid)) {
                $list[$reply->parentid]['replies'][] = $reply;
            }
        }
        return array_values($list);
    }

    /**
     * Counted votes, and the own ones. With separate groups only people of the own groups count.
     *
     * @param int[] $ids
     * @param int $groupid Only votes of this group, 0 for all the person may see
     * @return array Counts by id and choice; the key "own" holds the own choices by id
     */
    private function votes(array $ids, int $groupid = 0): array {
        global $DB;
        $list = ['own' => []];
        if (!$ids) {
            return $list;
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        [$who, $whoparams] = groups::sql($this->activity, $this->userid, 'v.userid', $groupid);
        $rows = $DB->get_recordset_sql(
            "SELECT v.interactionid, v.choice, COUNT(v.id) AS amount
               FROM {opencastvideo_votes} v
              WHERE v.interactionid $in AND $who
           GROUP BY v.interactionid, v.choice",
            $params + $whoparams
        );
        foreach ($rows as $row) {
            $list[$row->interactionid][(int) $row->choice] = (int) $row->amount;
        }
        $rows->close();
        $own = $DB->get_records_select(
            'opencastvideo_votes',
            "interactionid $in AND userid = :me",
            $params + ['me' => $this->userid]
        );
        foreach ($own as $row) {
            $list['own'][$row->interactionid] = (int) $row->choice;
        }
        return $list;
    }

    /**
     * Adds or changes a poll. New answers make the votes useless, so they are deleted then.
     *
     * @param \stdClass $event
     * @param int $id 0 for a new one
     * @param int $seconds
     * @param string $text
     * @param string[] $options
     * @return \stdClass
     */
    public function save_poll(\stdClass $event, int $id, int $seconds, string $text, array $options): \stdClass {
        global $DB;
        $this->activity->require('manage', $this->userid);
        $text = self::text($text, 500);
        $options = array_map(static fn(string $option): string => notes::clean($option, 200), $options);
        $options = array_values(array_unique(array_filter($options, 'strlen')));
        if (count($options) < 2 || count($options) > self::MAX_OPTIONS) {
            throw new \moodle_exception('error_polloptions', 'mod_opencastvideo', '', self::MAX_OPTIONS);
        }
        $fields = ['content' => $text, 'options' => json_encode($options, JSON_UNESCAPED_UNICODE)];
        if (!$id) {
            $where = ['opencastvideoid' => $this->activity->id, 'oceventid' => $event->oceventid, 'type' => self::POLL];
            if ($DB->count_records('opencastvideo_interactions', $where) >= self::MAX_POLLS) {
                throw new \moodle_exception('error_toomany', 'mod_opencastvideo');
            }
            return $this->insert($event, self::POLL, $seconds, $fields);
        }
        $row = $this->one($id, self::POLL);
        if ($row->options !== $fields['options']) {
            $DB->delete_records('opencastvideo_votes', ['interactionid' => $row->id]);
        }
        $fields['seconds'] = max(0, min((int) $event->duration, $seconds));
        $fields['timemodified'] = \core\di::get(\core\clock::class)->time();
        $DB->update_record('opencastvideo_interactions', ['id' => $row->id] + $fields);
        return $this->one($id, self::POLL);
    }

    /**
     * Deletes a poll with its votes.
     *
     * @param int $id
     */
    public function delete_poll(int $id): void {
        $this->activity->require('manage', $this->userid);
        $this->remove($this->one($id, self::POLL));
    }

    /**
     * Answers a poll.
     *
     * @param int $id
     * @param int $choice
     */
    public function answer_poll(int $id, int $choice): void {
        $this->activity->require('participate', $this->userid);
        $poll = $this->one($id, self::POLL);
        if (!isset(json_decode($poll->options, true)[$choice])) {
            throw new \invalid_parameter_exception('choice');
        }
        $this->store_vote((int) $poll->id, $choice);
    }

    /**
     * Polls of a video. Learners see the result after they have answered.
     *
     * @param string $eventid
     * @param int $groupid Only votes of this group, 0 for all
     * @return array[] With id, seconds, text, options, choice, and counts or null
     */
    public function polls(string $eventid, int $groupid = 0): array {
        global $DB;
        $where = ['opencastvideoid' => $this->activity->id, 'oceventid' => $eventid, 'type' => self::POLL];
        $rows = $DB->get_records('opencastvideo_interactions', $where, 'seconds, id');
        $votes = $this->votes(array_keys($rows), $groupid);
        $all = $this->activity->can('viewanalytics', $this->userid);
        $list = [];
        foreach ($rows as $row) {
            $options = json_decode((string) $row->options, true) ?: [];
            $choice = $votes['own'][$row->id] ?? null;
            $counts = array_map(static fn(int $i): int => $votes[$row->id][$i] ?? 0, array_keys($options));
            $list[] = [
                'id' => (int) $row->id,
                'seconds' => (int) $row->seconds,
                'text' => $row->content,
                'options' => $options,
                'choice' => $choice,
                'counts' => $all || $choice !== null ? $counts : null,
            ];
        }
        return $list;
    }

    /**
     * Marks the present part of the video as a key moment, or takes the mark away.
     *
     * @param \stdClass $event
     * @param int $seconds
     * @return bool Whether it is marked now
     */
    public function toggle_moment(\stdClass $event, int $seconds): bool {
        global $DB;
        $this->activity->require('participate', $this->userid);
        if (!$this->activity->record->enablemoments) {
            throw new \moodle_exception('error_off', 'mod_opencastvideo');
        }
        $start = intdiv(max(0, min((int) $event->duration, $seconds)), segments::LENGTH) * segments::LENGTH;
        $own = [
            'opencastvideoid' => $this->activity->id,
            'userid' => $this->userid,
            'oceventid' => $event->oceventid,
            'type' => self::MOMENT,
        ];
        $near = 'opencastvideoid = :opencastvideoid AND userid = :userid AND oceventid = :oceventid AND type = :type
            AND seconds > :low AND seconds <= :high';
        $range = $own + ['low' => $start - self::MOMENT_LENGTH, 'high' => $start];
        if ($DB->record_exists_select('opencastvideo_interactions', $near, $range)) {
            $DB->delete_records_select('opencastvideo_interactions', $near, $range);
            return false;
        }
        if ($DB->count_records('opencastvideo_interactions', $own) >= 200) {
            throw new \moodle_exception('error_toomany', 'mod_opencastvideo');
        }
        $this->insert($event, self::MOMENT, $start);
        return true;
    }

    /**
     * Key moments of a video, without names.
     *
     * Marks within half a minute count together, because nobody presses at the same second. With separate groups only those of
     * the own groups count.
     *
     * @param \stdClass $event
     * @return array[] With seconds, votes and own
     */
    public function moments(\stdClass $event): array {
        global $DB;
        [$who, $params] = groups::sql($this->activity, $this->userid, 'i.userid');
        $rows = $DB->get_records_sql(
            "SELECT i.id, i.seconds, i.userid
               FROM {opencastvideo_interactions} i
              WHERE i.opencastvideoid = :aid AND i.oceventid = :eventid AND i.type = :type AND $who
           ORDER BY i.seconds, i.id",
            ['aid' => $this->activity->id, 'eventid' => $event->oceventid, 'type' => self::MOMENT] + $params
        );
        $list = [];
        $last = -1;
        foreach ($rows as $row) {
            if ($last < 0 || $row->seconds - $list[$last]['seconds'] >= self::MOMENT_LENGTH) {
                $list[++$last] = ['seconds' => (int) $row->seconds, 'people' => []];
            }
            $list[$last]['people'][(int) $row->userid] = true;
        }
        return array_map(fn(array $moment): array => [
            'seconds' => $moment['seconds'],
            'votes' => count($moment['people']),
            'own' => isset($moment['people'][$this->userid]),
        ], $list);
    }
}
