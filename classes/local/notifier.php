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
 * Messages of the activity.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    /** Most teachers that get a message about one question. */
    private const MAX_TEACHERS = 20;

    /**
     * Tells the teachers about a new question. With separate groups only those who can see the person.
     *
     * @param activity $activity
     * @param \stdClass $event
     * @param \stdClass $question
     */
    public static function question(activity $activity, \stdClass $event, \stdClass $question): void {
        $asker = (int) $question->userid;
        $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $teachers = get_users_by_capability($activity->context, 'mod/opencastvideo:answer', "u.id, $fields", 'u.id', 0, 200);
        $teachers = array_filter($teachers, static fn(\stdClass $teacher): bool => (int) $teacher->id !== $asker
            && groups::can_see($activity, (int) $teacher->id, $asker)
            && $activity->is_open_to((int) $teacher->id));
        foreach (array_slice($teachers, 0, self::MAX_TEACHERS) as $teacher) {
            self::send('question', $activity, $event, $question, (int) $teacher->id);
        }
    }

    /**
     * Tells the person who asked about a reply.
     *
     * @param activity $activity
     * @param \stdClass $event
     * @param \stdClass $question
     * @param \stdClass $reply
     */
    public static function reply(activity $activity, \stdClass $event, \stdClass $question, \stdClass $reply): void {
        $asker = (int) $question->userid;
        $author = (int) $reply->userid;
        $visible = groups::can_see($activity, $asker, $author)
            || has_capability('moodle/site:accessallgroups', $activity->context, $author, false);
        if ($asker !== $author && $visible && $activity->is_open_to($asker)) {
            self::send('reply', $activity, $event, $reply, $asker, (int) $question->id);
        }
    }

    /**
     * Sends a message about a text at a time of a video.
     *
     * @param string $name question or reply
     * @param activity $activity
     * @param \stdClass $event
     * @param \stdClass $row
     * @param int $to
     * @param int $questionid
     */
    private static function send(
        string $name,
        activity $activity,
        \stdClass $event,
        \stdClass $row,
        int $to,
        int $questionid = 0
    ): void {
        $url = $activity->url('view', ['e' => $event->oceventid, 't' => $row->seconds]);
        $url->set_anchor('question-' . ($questionid ?: $row->id));
        $data = [
            'name' => fullname(\core_user::get_user((int) $row->userid)),
            'video' => $event->title,
            'time' => clock::text((int) $row->seconds),
            'text' => shorten_text($row->content, 1000),
        ];
        self::message($name, $activity, $to, (int) $row->userid, $data, $url);
    }

    /**
     * Sends a message in the language of the person who gets it.
     *
     * @param string $name Name of the message, and start of the names of its texts
     * @param activity $activity
     * @param int $to
     * @param int $from 0 for the system
     * @param array $data For the texts
     * @param \core\url $url
     */
    public static function message(string $name, activity $activity, int $to, int $from, array $data, \core\url $url): void {
        $user = \core_user::get_user($to);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }
        $before = force_current_language($user->lang ?: null);
        try {
            $data['activity'] = $activity->name();
            $data['course'] = format_string(get_course($activity->courseid)->fullname, true, [
                'context' => \core\context\course::instance($activity->courseid),
                'escape' => false,
            ]);
            $message = new \core\message\message();
            $message->component = 'mod_opencastvideo';
            $message->name = $name;
            $message->userfrom = $from ?: \core_user::get_noreply_user();
            $message->userto = $user;
            $message->courseid = $activity->courseid;
            $message->subject = get_string("message_{$name}_subject", 'mod_opencastvideo', $data);
            $text = get_string("message_{$name}_body", 'mod_opencastvideo', $data);
            $message->fullmessage = $text . "\n\n" . $url->out(false);
            $message->fullmessageformat = FORMAT_PLAIN;
            $link = \html_writer::link($url, get_string("message_{$name}_link", 'mod_opencastvideo'));
            $message->fullmessagehtml = \html_writer::tag('p', nl2br(s($text))) . \html_writer::tag('p', $link);
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $activity->name();
            message_send($message);
        } finally {
            force_current_language($before);
        }
    }
}
