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
 * Notes of one person as a sheet for learning: Markdown or PDF.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class note_exporter {
    /** Most slides in one PDF. */
    private const MAX_IMAGES = 200;

    /**
     * Exporter for the own notes.
     *
     * @param activity $activity
     * @param int $userid
     * @param string $eventid Empty for all videos of the activity
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var int */
        private readonly int $userid,
        /** @var string */
        private readonly string $eventid = ''
    ) {
    }

    /**
     * Notes with everything that is printed, by video.
     *
     * @return array[] With title and notes
     */
    private function videos(): array {
        $notes = new notes($this->activity, $this->userid);
        $list = [];
        foreach ($notes->get($this->eventid) as $note) {
            $event = $list[$note->oceventid]['event'] ?? library::get_event($note->oceventid);
            $list[$note->oceventid] ??= ['event' => $event, 'title' => $event->title ?? $note->oceventid, 'notes' => []];
            $list[$note->oceventid]['notes'][] = [
                'time' => clock::text((int) $note->seconds),
                'url' => $this->activity->url('view', ['e' => $note->oceventid, 't' => $note->seconds])->out(false),
                'text' => (string) $note->content,
                'image' => $notes->image($note),
            ];
        }
        return $list;
    }

    /**
     * Name of the file without its ending.
     *
     * @return string
     */
    private function filename(): string {
        return clean_filename($this->activity->name() . ' - ' . get_string('notes', 'mod_opencastvideo'));
    }

    /**
     * Notes as Markdown, and the images of the slides beside them.
     *
     * @return array Markdown, and files by their path
     */
    public function markdown(): array {
        $text = '# ' . self::line($this->activity->name()) . "\n";
        $files = [];
        foreach ($this->videos() as $video) {
            $text .= "\n## " . self::line($video['title']) . "\n";
            foreach ($video['notes'] as $note) {
                $text .= "\n### [{$note['time']}]({$note['url']})\n";
                if ($note['image']) {
                    $path = sprintf('slides/%03d-%s', count($files) + 1, $note['image']->get_filename());
                    $files[$path] = $note['image'];
                    $text .= "\n![" . get_string('slideat', 'mod_opencastvideo', $note['time']) . "]($path)\n";
                }
                $text .= $note['text'] !== '' ? "\n" . $note['text'] . "\n" : '';
            }
        }
        return [$text, $files];
    }

    /**
     * Text for one line of Markdown.
     *
     * @param string $text
     * @return string
     */
    private static function line(string $text): string {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Sends the Markdown file, in an archive if there are images.
     */
    public function send_markdown(): void {
        [$text, $files] = $this->markdown();
        if (!$files) {
            send_file($text, $this->filename() . '.md', 0, 0, true, true, 'text/markdown');
        }
        $path = make_request_directory() . '/notes.zip';
        $this->alone(static fn() => get_file_packer('application/zip')
            ->archive_to_pathname(['notes.md' => [$text]] + $files, $path));
        send_file($path, $this->filename() . '.zip', 0, 0, false, true, 'application/zip');
    }

    /**
     * Makes a file while the person makes no other one, because it takes much memory.
     *
     * @param \Closure $make
     * @return mixed
     */
    private function alone(\Closure $make): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('mod_opencastvideo')->get_lock("export_$this->userid", 5);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'mod_opencastvideo');
        }
        try {
            return $make();
        } finally {
            $lock->release();
        }
    }

    /**
     * Notes as PDF. Only the first slides are printed, because the file is built in memory.
     *
     * @return string
     */
    public function pdf(): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf();
        $pdf->SetTitle($this->activity->name());
        $pdf->SetAuthor(fullname(\core_user::get_user($this->userid)));
        $pdf->setPrintHeader(false);
        $pdf->setMargins(18, 18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();
        $pdf->writeHTML('<h1>' . s($this->activity->name()) . '</h1>');
        $images = 0;
        foreach ($this->videos() as $video) {
            $pdf->Ln(3);
            $pdf->writeHTML('<h2>' . s($video['title']) . '</h2>');
            foreach ($video['notes'] as $note) {
                if ($note['image'] && ++$images > self::MAX_IMAGES) {
                    $note['image'] = null;
                }
                $this->pdf_note($pdf, $note);
            }
        }
        if ($images > self::MAX_IMAGES) {
            $pdf->Ln(5);
            $pdf->writeHTML('<p><i>' . s(get_string('notes_pdflimit', 'mod_opencastvideo', self::MAX_IMAGES)) . '</i></p>');
        }
        return $pdf->Output('', 'S');
    }

    /**
     * Adds a note to the PDF.
     *
     * @param \pdf $pdf
     * @param array $note
     */
    private function pdf_note(\pdf $pdf, array $note): void {
        $pdf->Ln(3);
        $image = $note['image'] ? $note['image']->get_content() : '';
        $info = $image !== '' ? @getimagesizefromstring($image) : false;
        $width = 110;
        $height = $info ? $width * $info[1] / max(1, $info[0]) : 0;
        if ($pdf->GetY() + $height + 14 > $pdf->getPageHeight() - 18) {
            // The time, the slide and the start of the text stay together.
            $pdf->AddPage();
        }
        $pdf->writeHTML('<b><a href="' . s($note['url']) . '">' . $note['time'] . '</a></b>');
        if ($info) {
            $pdf->Image('@' . $image, 18, $pdf->GetY() + 1, $width, $height);
            $pdf->SetY($pdf->GetY() + $height + 3);
        }
        if ($note['text'] !== '') {
            $pdf->writeHTML('<p>' . nl2br(s($note['text'])) . '</p>');
        }
    }

    /**
     * Sends the PDF.
     */
    public function send_pdf(): void {
        \core_php_time_limit::raise(120);
        raise_memory_limit(MEMORY_EXTRA);
        send_file($this->alone($this->pdf(...)), $this->filename() . '.pdf', 0, 0, true, true, 'application/pdf');
    }
}
