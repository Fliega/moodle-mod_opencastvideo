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

use mod_opencastvideo\opencast\api_exception;

/**
 * Private notes with a time in the video and, if wanted, the slide that was shown.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notes {
    /** Area for the images of the slides. */
    public const FILEAREA = 'note';
    /** Most notes of one person in one activity. */
    public const MAX_NOTES = 1000;
    /** Longest note. */
    public const MAX_TEXT = 5000;

    /**
     * Notes of a person.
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
     * Notes in the order of the video.
     *
     * @param string $eventid Empty for all videos of the activity
     * @return \stdClass[]
     */
    public function get(string $eventid = ''): array {
        global $DB;
        $own = ['opencastvideoid' => $this->activity->id, 'userid' => $this->userid];
        return $DB->get_records('opencastvideo_notes', $own + ($eventid !== '' ? ['oceventid' => $eventid] : []), 'seconds, id');
    }

    /**
     * One own note.
     *
     * @param int $id
     * @return \stdClass
     */
    private function one(int $id): \stdClass {
        global $DB;
        $own = ['id' => $id, 'opencastvideoid' => $this->activity->id, 'userid' => $this->userid];
        return $DB->get_record('opencastvideo_notes', $own, '*', MUST_EXIST);
    }

    /**
     * Adds a note.
     *
     * @param \stdClass $event Row of the video
     * @param int $seconds
     * @param string $content
     * @param bool $slide Whether to keep the slide of this moment
     * @return \stdClass
     */
    public function add(\stdClass $event, int $seconds, string $content, bool $slide): \stdClass {
        global $DB;
        $own = ['opencastvideoid' => $this->activity->id, 'userid' => $this->userid];
        if ($DB->count_records('opencastvideo_notes', $own) >= self::MAX_NOTES) {
            throw new \moodle_exception('error_toomanynotes', 'mod_opencastvideo', '', self::MAX_NOTES);
        }
        $image = $slide ? $this->slide($event, $seconds) : null;
        $content = self::clean($content);
        if ($content === '' && !$image) {
            throw new \moodle_exception($slide ? 'error_noslide' : 'error_emptytext', 'mod_opencastvideo');
        }
        $now = \core\di::get(\core\clock::class)->time();
        $id = $DB->insert_record('opencastvideo_notes', $own + [
            'oceventid' => $event->oceventid,
            'seconds' => max(0, min((int) $event->duration, $seconds)),
            'content' => $content,
            'hasimage' => (int) (bool) $image,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        if ($image) {
            get_file_storage()->create_file_from_string([
                'contextid' => $this->activity->context->id,
                'component' => 'mod_opencastvideo',
                'filearea' => self::FILEAREA,
                'itemid' => $id,
                'filepath' => '/',
                'filename' => 'slide.' . $image['type'],
                'userid' => $this->userid,
            ], $image['data']);
        }
        return $this->one($id);
    }

    /**
     * Image of the slide that is shown at a time.
     *
     * @param \stdClass $event
     * @param int $seconds
     * @return array|null
     */
    private function slide(\stdClass $event, int $seconds): ?array {
        try {
            return previews::download(previews::slide($event, $seconds));
        } catch (api_exception $e) {
            debugging($e->getMessage() . ' ' . $e->debuginfo, DEBUG_DEVELOPER);
            return null;
        }
    }

    /**
     * Changes the text of a note.
     *
     * @param int $id
     * @param string $content
     * @return \stdClass
     */
    public function update(int $id, string $content): \stdClass {
        global $DB;
        $note = $this->one($id);
        $note->content = self::clean($content);
        if ($note->content === '' && !$note->hasimage) {
            throw new \moodle_exception('error_emptytext', 'mod_opencastvideo');
        }
        $note->timemodified = \core\di::get(\core\clock::class)->time();
        $DB->update_record('opencastvideo_notes', $note);
        return $note;
    }

    /**
     * Deletes a note with its image.
     *
     * @param int $id
     */
    public function delete(int $id): void {
        global $DB;
        $note = $this->one($id);
        get_file_storage()->delete_area_files($this->activity->context->id, 'mod_opencastvideo', self::FILEAREA, $note->id);
        $DB->delete_records('opencastvideo_notes', ['id' => $note->id]);
    }

    /**
     * Image of a note.
     *
     * @param \stdClass $note
     * @return \stored_file|null
     */
    public function image(\stdClass $note): ?\stored_file {
        if (!$note->hasimage) {
            return null;
        }
        $area = [$this->activity->context->id, 'mod_opencastvideo', self::FILEAREA, (int) $note->id, 'id', false];
        $files = get_file_storage()->get_area_files(...$area);
        return $files ? reset($files) : null;
    }

    /**
     * Address of the image of a note.
     *
     * @param \stdClass $note
     * @return string Empty if there is none
     */
    public function image_url(\stdClass $note): string {
        $file = $this->image($note);
        if (!$file) {
            return '';
        }
        $context = $this->activity->context->id;
        return \core\url::make_pluginfile_url($context, 'mod_opencastvideo', self::FILEAREA, $note->id, '/', $file->get_filename())
            ->out(false);
    }

    /**
     * Text without spaces at the ends and without control characters.
     *
     * @param string $text
     * @param int $length
     * @return string
     */
    public static function clean(string $text, int $length = self::MAX_TEXT): string {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', fix_utf8($text));
        return \core_text::substr(trim($text), 0, $length);
    }
}
