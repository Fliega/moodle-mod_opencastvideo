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

use mod_opencastvideo\tests\testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\opencast\url_signer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\opencast\config::class)]
/**
 * Signed addresses open only what they were made for, and only for a while.
 *
 * @covers     \mod_opencastvideo\opencast\url_signer
 * @covers     \mod_opencastvideo\opencast\config
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class url_signer_test extends testcase {
    /**
     * The address holds the policy and a signature over it.
     */
    public function test_build(): void {
        $url = url_signer::build('https://a.example/static/a b.mp4?x=1', 'moodle', 'secret', 1000, '192.0.2.7');
        $this->assertStringStartsWith('https://a.example/static/a b.mp4?x=1&policy=', $url);
        parse_str(explode('?', $url)[1], $query);
        $policy = base64_decode(strtr($query['policy'], '-_', '+/'));
        $condition = '{"DateLessThan":1000000,"IpAddress":"192.0.2.7"}';
        $resource = 'https:\/\/a.example\/static\/a b.mp4?x=1';
        $this->assertSame('{"Statement":{"Condition":' . $condition . ',"Resource":"' . $resource . '"}}', $policy);
        $this->assertSame('moodle', $query['keyId']);
        $this->assertSame(hash_hmac('sha256', $policy, 'secret'), $query['signature']);
        $this->assertStringNotContainsString('=', $query['policy']);
    }

    /**
     * Addresses are signed only when the site is set up for it.
     */
    public function test_settings(): void {
        $url = 'https://a.example/a.mp4';
        $this->assertSame($url, (new url_signer(new config()))->sign($url));
        $this->connect(['signing' => 'key', 'signkeyid' => 'moodle', 'signsecret' => 'secret', 'signvalidity' => 1]);
        $clock = $this->mock_clock_with_frozen(1000000);
        $signed = (new url_signer(new config()))->sign($url);
        parse_str(explode('?', $signed)[1], $query);
        $policy = json_decode(base64_decode(strtr($query['policy'], '-_', '+/')), true);
        // One second would break every video, so the lowest time is five minutes.
        $this->assertSame(($clock->time() + 300) * 1000, $policy['Statement']['Condition']['DateLessThan']);
        $this->assertArrayNotHasKey('IpAddress', $policy['Statement']['Condition']);
        $this->connect(['signing' => 'api']);
        $this->assertSame($url, (new url_signer(new config()))->sign($url));
    }
}
