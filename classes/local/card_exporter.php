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
 * Cards for learning in the formats of other programs.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_exporter {
    /** @var array[] With question and answer */
    private readonly array $cards;

    /**
     * Cards of an activity.
     *
     * @param activity $activity
     * @param int $id Row of the text
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        int $id
    ) {
        global $DB;
        $own = ['id' => $id, 'opencastvideoid' => $activity->id, 'type' => enrichment::CARDS];
        $row = $DB->get_record('opencastvideo_aicache', $own, '*', MUST_EXIST);
        $this->cards = enrichment::parse_cards((string) $row->content);
    }

    /**
     * One card in each line, as Anki reads it.
     *
     * @return string
     */
    public function anki(): string {
        $lines = ['#separator:tab', '#html:false'];
        foreach ($this->cards as $card) {
            $lines[] = self::cell($card['question']) . "\t" . self::cell($card['answer']);
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * Text without the signs that separate cells and lines.
     *
     * @param string $text
     * @return string
     */
    private static function cell(string $text): string {
        // A quotation mark at the start would open a cell over several lines.
        return ltrim(preg_replace('/\s+/u', ' ', $text), '"');
    }

    /**
     * Essay questions with the answer as information for graders, in the XML format of Moodle.
     *
     * @return string
     */
    public function xml(): string {
        $writer = new \XMLWriter();
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('quiz');
        $writer->startElement('question');
        $writer->writeAttribute('type', 'category');
        $writer->startElement('category');
        $writer->writeElement('text', '$course$/top/' . str_replace('/', '//', $this->activity->name()));
        $writer->endElement();
        $writer->endElement();
        foreach ($this->cards as $card) {
            $writer->startElement('question');
            $writer->writeAttribute('type', 'essay');
            $writer->startElement('name');
            $writer->writeElement('text', shorten_text($card['question'], 100));
            $writer->endElement();
            self::text($writer, 'questiontext', $card['question']);
            $writer->writeElement('defaultgrade', '1');
            $writer->writeElement('responseformat', 'plain');
            $writer->writeElement('responserequired', '1');
            $writer->writeElement('responsefieldlines', '5');
            self::text($writer, 'graderinfo', $card['answer']);
            $writer->endElement();
        }
        $writer->endElement();
        $writer->endDocument();
        return $writer->outputMemory();
    }

    /**
     * Text with its format.
     *
     * @param \XMLWriter $writer
     * @param string $name
     * @param string $text
     */
    private static function text(\XMLWriter $writer, string $name, string $text): void {
        $writer->startElement($name);
        $writer->writeAttribute('format', 'html');
        $writer->writeElement('text', '<p>' . s($text) . '</p>');
        $writer->endElement();
    }
}
