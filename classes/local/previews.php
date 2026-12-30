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

use mod_opencastvideo\opencast\api_client;
use mod_opencastvideo\opencast\url_signer;

/**
 * Preview images, kept in Moodle.
 *
 * A list of forty lectures would else ask for forty signed addresses, and they would end while the page is open.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class previews {
    /** Area in the context of the site. */
    public const FILEAREA = 'preview';
    /** Largest image, in bytes. */
    public const MAX_SIZE = 5242880;
    /** Images that browsers show, and their ending. */
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];

    /**
     * Preview image of a video.
     *
     * @param \stdClass $event Row of the video
     * @return \stored_file|null
     */
    public static function file(\stdClass $event): ?\stored_file {
        if (!$event->preview || in_array($event->status, [library::MISSING, library::UNPUBLISHED], true)) {
            return null;
        }
        $context = \core\context\system::instance();
        $storage = get_file_storage();
        $prefix = substr(sha1($event->preview), 0, 16);
        $area = [$context->id, 'mod_opencastvideo', self::FILEAREA, (int) $event->id];
        foreach ($storage->get_area_files(...[...$area, 'id', false]) as $file) {
            if (str_starts_with($file->get_filename(), $prefix)) {
                return $file;
            }
        }
        $episode = library::episode($event->oceventid);
        $image = self::download($episode['preview'] ?? '');
        if (!$image) {
            return null;
        }
        $storage->delete_area_files(...$area);
        try {
            return $storage->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_opencastvideo',
                'filearea' => self::FILEAREA,
                'itemid' => (int) $event->id,
                'filepath' => '/',
                'filename' => $prefix . '.' . $image['type'],
            ], $image['data']);
        } catch (\stored_file_creation_exception | \file_exception) {
            // Another request has stored it at the same moment.
            $files = $storage->get_area_files(...[...$area, 'id', false]);
            return $files ? reset($files) : null;
        }
    }

    /**
     * Downloads an image and makes sure that it is one.
     *
     * @param string $url
     * @return array|null With data and type
     */
    public static function download(string $url): ?array {
        if ($url === '') {
            return null;
        }
        $data = \core\di::get(api_client::class)->download(\core\di::get(url_signer::class)->sign($url, ''), self::MAX_SIZE);
        $info = @getimagesizefromstring($data);
        $type = self::TYPES[$info[2] ?? 0] ?? null;
        return $type ? ['data' => $data, 'type' => $type] : null;
    }

    /**
     * Address of the slide that is shown at a time, as Opencast gives it.
     *
     * @param \stdClass $event
     * @param int $seconds
     * @return string Empty if there are no slides
     */
    public static function slide(\stdClass $event, int $seconds): string {
        $found = '';
        foreach (library::episode($event->oceventid)['slides'] ?? [] as $slide) {
            // Positions are whole seconds. A slide that starts within this second belongs to it.
            if ($slide['start'] < ($seconds + 1) * 1000 || $found === '') {
                $found = $slide['url'];
            }
        }
        return $found;
    }

    /**
     * Signed address of the slide that is shown at a time.
     *
     * @param \stdClass $event
     * @param int $seconds
     * @return string Empty if there are no slides
     */
    public static function slide_url(\stdClass $event, int $seconds): string {
        $found = self::slide($event, $seconds);
        return $found === '' ? '' : \core\di::get(url_signer::class)->sign($found);
    }

    /**
     * Address of the preview image.
     *
     * @param activity $activity
     * @param \stdClass $event
     * @param int $seconds For the slide at this moment, 0 for the picture of the whole video
     * @return string Empty if there is none
     */
    public static function url(activity $activity, \stdClass $event, int $seconds = 0): string {
        if (!$event->preview) {
            return '';
        }
        // The last part changes with the image, so browsers can keep it for long.
        $params = ['e' => $event->oceventid, 'v' => substr(sha1($event->preview), 0, 8)];
        return $activity->url('preview', $params + ($seconds && $event->hasslides ? ['t' => $seconds] : []))->out(false);
    }
}
