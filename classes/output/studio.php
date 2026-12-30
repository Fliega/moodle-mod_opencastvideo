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

namespace mod_opencastvideo\output;

use mod_opencastvideo\ai\factory;
use mod_opencastvideo\local\access;
use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\chapters;
use mod_opencastvideo\local\enrichment;
use mod_opencastvideo\local\index;
use mod_opencastvideo\local\interactions;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\tokens;
use mod_opencastvideo\local\uploads;
use mod_opencastvideo\opencast\api_client;

/**
 * Page where teachers upload and prepare a video.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class studio implements \core\output\renderable, \core\output\templatable {
    /**
     * Page for one teacher.
     *
     * @param activity $activity
     * @param \stdClass|null $event Row of the video, null if there is none
     * @param int $userid
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var \stdClass|null */
        private readonly ?\stdClass $event,
        /** @var int */
        private readonly int $userid
    ) {
    }

    #[\Override]
    public function export_for_template(\core\output\renderer_base $output): array {
        $course = \core\context\course::instance($this->activity->courseid);
        $canupload = !$this->activity->is_hub()
            && has_capability('mod/opencastvideo:upload', $course, $this->userid)
            && \core\di::get(api_client::class)->is_configured();
        $record = $this->activity->record;
        $access = new access($this->activity->courseid, $this->userid);
        $foreign = $canupload && $record->displaymode === activity::MODE_SERIES && $record->ocseriesid
            && !$access->can_upload_to_series($record->ocseriesid);
        $ready = $this->event && $this->event->status === library::READY;
        $events = $this->activity->is_hub() ? [] : array_values(library::events($this->activity));
        $data = [
            'cmid' => (int) $this->activity->cm->id,
            'viewurl' => $this->activity->url('view', $this->event ? ['e' => $this->event->oceventid] : [])->out(false),
            'hub' => $this->activity->is_hub(),
            'upload' => $canupload && !$foreign ? $this->upload() : null,
            'foreign' => $canupload && $foreign,
            'video' => $ready ? $this->video() : null,
            'waiting' => $this->event && !$ready,
            'videos' => count($events) > 1 ? array_map(fn(\stdClass $event): array => [
                'title' => $event->title,
                'url' => $this->activity->url('studio', ['e' => $event->oceventid])->out(false),
                'selected' => $event->oceventid === $this->event?->oceventid,
            ], $events) : null,
        ];
        $data['config'] = json_encode($this->config($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        return $data;
    }

    /**
     * Settings for the script.
     *
     * @param array $data
     * @return array
     */
    private function config(array $data): array {
        return [
            'cmid' => $data['cmid'],
            'eventid' => $this->event->oceventid ?? '',
            'duration' => (int) ($this->event->duration ?? 0),
            'chapters' => $data['video'] ? chapters::get($this->activity->id, $this->event->oceventid) : [],
            'polls' => $data['video'] ? (new interactions($this->activity, $this->userid))->polls($this->event->oceventid) : [],
            'viewurl' => $data['viewurl'],
            'joins' => uploads::can_join(),
            'maxsize' => uploads::max_size(),
            'extensions' => uploads::EXTENSIONS,
            'maxclips' => uploads::MAX_CLIPS,
            'lang' => current_language(),
        ];
    }

    /**
     * Choices of the upload.
     *
     * @return array
     */
    private function upload(): array {
        $fixed = $this->activity->record->displaymode === activity::MODE_SERIES ? (string) $this->activity->record->ocseriesid : '';
        $series = [];
        if ($fixed === '') {
            $access = new access($this->activity->courseid, $this->userid);
            foreach ($access->own_series(!$access->is_unlimited()) as $id => $title) {
                $series[] = ['id' => $id, 'title' => $title];
            }
            $series[] = ['id' => '', 'title' => get_string('upload_newseries', 'mod_opencastvideo')];
        }
        $workflows = [];
        foreach (uploads::workflows() as $id => $title) {
            $workflows[] = ['id' => $id, 'title' => $title];
        }
        return [
            'presenter' => fullname(\core_user::get_user($this->userid)),
            'title' => $this->event ? '' : $this->activity->name(),
            'series' => count($series) > 1 ? $series : null,
            'workflows' => count($workflows) > 1 ? $workflows : null,
            'accept' => implode(',', array_map(static fn(string $type): string => ".$type", uploads::EXTENSIONS)),
            'limit' => get_string('upload_limit', 'mod_opencastvideo', display_size(uploads::max_size(), 0)),
            'replaces' => $this->event && $this->activity->record->displaymode === activity::MODE_SINGLE,
        ];
    }

    /**
     * Everything about a video that can be watched.
     *
     * @return array
     */
    private function video(): array {
        $event = $this->event;
        index::ensure($event);
        $watch = $this->activity->url('view', ['e' => $event->oceventid]);
        $embed = $this->activity->url(
            'embed',
            $this->activity->record->displaymode === activity::MODE_SERIES ? ['e' => $event->oceventid] : []
        );
        $guests = tokens::guests_allowed() && $this->activity->can('createguestlink', $this->userid);
        return [
            'title' => $event->title,
            'watchurl' => $watch->out(false),
            'embed' => \core\output\html_writer::tag('iframe', '', [
                'src' => $embed->out(false),
                'title' => $event->title,
                'width' => '100%',
                'style' => 'aspect-ratio: 16 / 10; border: 0;',
                'allow' => 'autoplay; fullscreen; picture-in-picture',
                'allowfullscreen' => 'allowfullscreen',
                'loading' => 'lazy',
            ]),
            'canguest' => $guests,
            'maxdays' => tokens::max_days(),
            'guests' => $guests ? $this->guests() : [],
            'ai' => $this->ai(),
        ];
    }

    /**
     * Open guest links.
     *
     * @return array[]
     */
    private function guests(): array {
        $format = get_string('strftimedate', 'core_langconfig');
        return array_map(static fn(\stdClass $row): array => [
            'id' => (int) $row->id,
            'label' => $row->label,
            'until' => userdate((int) $row->timeexpires, $format),
            'uses' => (int) $row->uses,
            'title' => library::get_event((string) $row->oceventid)->title ?? '',
        ], array_values(tokens::guests($this->activity)));
    }

    /**
     * Texts of the AI service.
     *
     * @return array|null Null if this is off
     */
    private function ai(): ?array {
        $factory = \core\di::get(factory::class);
        $provider = $factory->get($this->activity->context->id, $this->userid);
        $rows = array_values(enrichment::get($this->activity->id, $this->event->oceventid, false));
        if (!$this->activity->can('generateai', $this->userid) || (!$provider->is_enabled() && !$rows)) {
            return null;
        }
        $languages = [];
        $spoken = index::languages($this->event->oceventid);
        foreach (get_string_manager()->get_list_of_languages(null, 'iso6391') as $code => $name) {
            if (strlen($code) === 2) {
                $languages[] = ['code' => $code, 'name' => $name, 'selected' => $code === ($spoken[0] ?? '')];
            }
        }
        return [
            'enabled' => $provider->is_enabled(),
            'provider' => $provider->get_name(),
            'policy' => $factory->needs_policy($this->userid),
            'captions' => (bool) $spoken,
            'languages' => $languages,
            'texts' => array_map(fn(\stdClass $row): array => [
                'id' => (int) $row->id,
                'type' => $row->type,
                'title' => get_string('ai_' . $row->type, 'mod_opencastvideo'),
                'lang' => $row->lang,
                'language' => index::language_name($row->lang),
                'content' => (string) $row->content,
                'waiting' => $row->status === enrichment::QUEUED,
                'failed' => $row->status === enrichment::FAILED,
                'ready' => $row->status === enrichment::READY,
                'error' => (string) $row->error,
                'published' => (bool) $row->published,
                'cards' => $row->type === enrichment::CARDS && $row->status === enrichment::READY,
                'exporturl' => $this->activity->url('cards', ['a' => $row->id])->out(false),
            ], $rows),
        ];
    }
}
