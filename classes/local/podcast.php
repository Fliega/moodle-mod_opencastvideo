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
 * Lectures of a course as a podcast for one person.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class podcast {
    /**
     * Podcast of a person.
     *
     * @param \stdClass $course
     * @param int $userid
     * @param string $secret
     */
    public function __construct(
        /** @var \stdClass */
        private readonly \stdClass $course,
        /** @var int */
        private readonly int $userid,
        /** @var string */
        private readonly string $secret
    ) {
    }

    /**
     * Videos the person may listen to now.
     *
     * @return array[] With activity and event, by the id of the event
     */
    public function items(): array {
        $list = [];
        foreach (activity::visible_in_course($this->course, $this->userid) as $activity) {
            if (!$activity->record->enablepodcast || !$activity->can('usepodcast', $this->userid)) {
                continue;
            }
            foreach (library::events($activity) as $event) {
                if ($event->status === library::READY) {
                    $list[$event->oceventid] ??= ['activity' => $activity, 'event' => $event];
                }
            }
        }
        uasort($list, static fn(array $a, array $b): int => $b['event']->timestart <=> $a['event']->timestart);
        return $list;
    }

    /**
     * Feed.
     *
     * @return string XML
     */
    public function xml(): string {
        $itunes = 'http://www.itunes.com/dtds/podcast-1.0.dtd';
        $context = \core\context\course::instance($this->course->id);
        $title = format_string($this->course->fullname, true, ['context' => $context, 'escape' => false]);
        $writer = new \XMLWriter();
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('rss');
        $writer->writeAttribute('version', '2.0');
        $writer->writeAttribute('xmlns:itunes', $itunes);
        $writer->startElement('channel');
        $writer->writeElement('title', $title);
        $writer->writeElement('link', (new \core\url('/course/view.php', ['id' => $this->course->id]))->out(false));
        $writer->writeElement('description', get_string('podcastof', 'mod_opencastvideo', $title));
        $writer->writeElement('language', str_replace('_', '-', current_language()));
        // Keeps the private feed out of public directories.
        $writer->writeElement('itunes:block', 'Yes');
        $writer->writeElement('itunes:explicit', 'false');
        foreach ($this->items() as $item) {
            $this->item($writer, $item['activity'], $item['event']);
        }
        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();
        return $writer->outputMemory();
    }

    /**
     * One episode.
     *
     * @param \XMLWriter $writer
     * @param activity $activity
     * @param \stdClass $event
     */
    private function item(\XMLWriter $writer, activity $activity, \stdClass $event): void {
        $writer->startElement('item');
        $writer->writeElement('title', $event->title);
        $writer->writeElement('description', trim($activity->name() . "\n" . $event->description));
        $writer->writeElement('link', $activity->url('view', ['e' => $event->oceventid])->out(false));
        if ($event->timestart) {
            $writer->writeElement('pubDate', gmdate(DATE_RSS, (int) $event->timestart));
        }
        $writer->writeElement('itunes:duration', (string) $event->duration);
        if ($event->presenter) {
            $writer->writeElement('itunes:author', $event->presenter);
        }
        $writer->startElement('guid');
        $writer->writeAttribute('isPermaLink', 'false');
        $writer->text($event->oceventid);
        $writer->endElement();
        // The file itself is reached through Moodle, because a signed address would have ended when the app loads it.
        $url = new \core\url('/mod/opencastvideo/rss.php', ['token' => $this->secret, 'e' => $event->oceventid]);
        $writer->startElement('enclosure');
        $writer->writeAttribute('url', $url->out(false));
        $writer->writeAttribute('length', (string) $event->audiosize);
        $writer->writeAttribute('type', $event->audiotype ?: 'video/mp4');
        $writer->endElement();
        $writer->endElement();
    }
}
