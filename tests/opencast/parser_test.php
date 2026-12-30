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

namespace mod_opencastvideo\opencast;

use mod_opencastvideo\local\library;
use mod_opencastvideo\tests\fake_opencast;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\opencast\episode_parser::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\opencast\mpeg7::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\opencast\vtt::class)]
/**
 * What Opencast answers is read correctly, also when parts are missing or strange.
 *
 * @covers     \mod_opencastvideo\opencast\episode_parser
 * @covers     \mod_opencastvideo\opencast\mpeg7
 * @covers     \mod_opencastvideo\opencast\vtt
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class parser_test extends \basic_testcase {
    /**
     * A complete video gives streams, captions, slides and texts.
     */
    public function test_complete(): void {
        $episode = episode_parser::parse((new fake_opencast())->events[fake_opencast::LECTURE], ['engage-player']);
        $this->assertSame(library::READY, $episode['status']);
        $this->assertSame(['presenter', 'presentation'], array_column($episode['streams'], 'content'));
        $this->assertSame([true, false], array_column($episode['streams'], 'audio'));
        $this->assertSame(60, $episode['duration']);
        $this->assertSame([0, 20400, 40400], array_column($episode['slides'], 'start'));
        $this->assertSame('en', $episode['captions'][0]['lang']);
        $this->assertStringEndsWith('/texts.xml', $episode['texts']);
        $this->assertStringEndsWith('/slide0.jpg', $episode['preview']);
    }

    /**
     * States of a video that cannot be watched.
     *
     * @dataProvider states
     * @param array $event
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('states')]
    public function test_state(array $event, string $expected): void {
        $this->assertSame($expected, episode_parser::parse($event)['status']);
    }

    /**
     * Events without a video.
     *
     * @return array[]
     */
    public static function states(): array {
        $draft = ['channel' => 'internal', 'media' => [['mediatype' => 'video/mp4', 'url' => 'https://a.example/a.mp4']]];
        $script = ['channel' => 'api', 'media' => [['mediatype' => 'video/mp4', 'url' => 'javascript:alert(1)']]];
        return [
            'nothing known' => [[], library::PROCESSING],
            'working' => [['processing_state' => 'RUNNING'], library::PROCESSING],
            'failed' => [['processing_state' => 'FAILED'], library::FAILED],
            'only a draft' => [['processing_state' => 'SUCCEEDED', 'publications' => [$draft]], library::UNPUBLISHED],
            'address that is not for the web' => [
                ['processing_state' => 'SUCCEEDED', 'publications' => [$script]],
                library::UNPUBLISHED,
            ],
        ];
    }

    /**
     * Languages of captions come from a tag or from the flavor. Playlists win over their parts.
     */
    public function test_captions_and_playlists(): void {
        $file = static fn(string $flavor, string $type, string $name, array $more = []): array =>
            ['flavor' => $flavor, 'mediatype' => $type, 'url' => "https://a.example/$name"] + $more;
        $episode = episode_parser::parse(['publications' => [[
            'channel' => 'api',
            'media' => [
                $file('presenter/delivery', 'application/x-mpegURL', 'master.m3u8', ['is_master_playlist' => true]),
                $file('presenter/delivery', 'application/x-mpegURL', 'part.m3u8', ['is_master_playlist' => false]),
                $file('presenter/delivery', 'audio/mpeg', 'a.mp3', ['size' => 5]),
            ],
            'attachments' => [
                $file('captions/vtt+de', 'text/vtt', 'de.vtt'),
                $file('captions/delivery', 'text/vtt', 'fr.vtt', ['tags' => ['lang:fr']]),
            ],
        ]]]);
        $this->assertCount(1, $episode['streams'][0]['hls']);
        $this->assertSame(['de', 'fr'], array_column($episode['captions'], 'lang'));
        $this->assertSame(5, $episode['audio'][0]['size']);
    }

    /**
     * Texts of slides with their times.
     */
    public function test_slide_texts(): void {
        $segments = mpeg7::parse(file_get_contents(fake_opencast::file('texts.xml')));
        $this->assertSame(['Introduction', 'Merge sort', 'Summary'], array_column($segments, 'text'));
        $this->assertSame([0, 20000, 40000], array_column($segments, 'start'));
        $this->assertSame(100500, mpeg7::milliseconds('T00:01:40:500F1000'));
        $this->assertSame(100500, mpeg7::milliseconds('PT1M40S500N1000F'));
        $this->assertSame(0, mpeg7::milliseconds('soon'));
        $this->assertSame([], mpeg7::parse('<a'));
        $this->assertSame([], mpeg7::parse('<!DOCTYPE a [<!ENTITY b "c">]><a>&b;</a>'));
    }

    /**
     * Captions are read as plain text and can be written again.
     */
    public function test_vtt(): void {
        $text = "\xEF\xBB\xBFWEBVTT\r\n\r\nNOTE a remark\r\n\r\n1\r\n00:01.500 --> 00:03.000 align:start\r\n"
            . "<v Ann>Merge &amp; sort</v>\r\nfor n &lt; 5\r\n\r\n01:00:00.000 --> 01:00:01.000\r\nEnd\r\n";
        $cues = vtt::parse($text);
        $this->assertCount(2, $cues);
        $this->assertSame([1500, 3000, 'Merge & sort for n < 5'], array_values($cues[0]));
        $this->assertSame(3600000, $cues[1]['start']);
        $this->assertSame($cues, vtt::parse(vtt::build($cues)));
        $this->assertSame([], vtt::parse('no captions'));
    }
}
