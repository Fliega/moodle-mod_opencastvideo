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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\opencast\api_client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_opencastvideo\opencast\api_exception::class)]
/**
 * Real requests to a small server on this computer.
 *
 * @covers     \mod_opencastvideo\opencast\api_client
 * @covers     \mod_opencastvideo\opencast\api_exception
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class api_client_test extends \advanced_testcase {
    /** @var resource|null The server */
    private $process = null;
    /** @var array Its input and output */
    private array $pipes = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Moodle blocks addresses of the own computer unless an administrator allows them.
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
    }

    #[\Override]
    protected function tearDown(): void {
        if ($this->process) {
            array_map('fclose', $this->pipes);
            proc_close($this->process);
            $this->process = null;
        }
        parent::tearDown();
    }

    /**
     * Starts the server.
     *
     * @param string $certificate File with certificate and key, empty for a server without encryption
     * @return string Its address
     */
    private function start(string $certificate = ''): string {
        $command = [PHP_BINARY, __DIR__ . '/../fixtures/stub_server.php', $certificate];
        $this->process = proc_open($command, [['pipe', 'r'], ['pipe', 'w']], $this->pipes);
        return ($certificate ? 'https' : 'http') . '://127.0.0.1:' . trim(fgets($this->pipes[1]));
    }

    /**
     * Client for an address.
     *
     * @param string $url
     * @return api_client
     */
    private function client(string $url): api_client {
        foreach (['apiurl' => $url, 'apiusername' => 'moodle', 'apipassword' => 'plum', 'apitimeout' => 3] as $name => $value) {
            set_config($name, $value, 'mod_opencastvideo');
        }
        return new api_client(new config());
    }

    /**
     * Error of a request. It never holds the password, and people see neither the address nor the answer of the server.
     *
     * @param callable $request
     * @return api_exception
     */
    private function failure(callable $request): api_exception {
        try {
            $request();
        } catch (api_exception $e) {
            $this->assertStringNotContainsString('plum', $e->getMessage() . $e->debuginfo);
            foreach (['127.0.0.1', '/opt/', '/api/'] as $detail) {
                $this->assertStringNotContainsString($detail, get_string($e->errorcode, 'mod_opencastvideo'));
            }
            return $e;
        }
        $this->fail('The request has worked');
    }

    /**
     * The service account and the wanted version go with every request, and ids stay one part of the address.
     */
    public function test_request(): void {
        $client = $this->client($this->start() . '/admin/');
        $head = $client->get_event('a?b#c')['head'];
        $this->assertStringStartsWith('GET /admin/api/events/a%3Fb%23c?withpublications=true&', $head);
        $this->assertStringContainsString('Authorization: Basic ' . base64_encode('moodle:plum'), $head);
        $this->assertStringContainsString('Accept: application/v1.8.0+json', $head);
        $answer = json_decode($client->ingest_catalog('<package/>', '<title>A & B</title>'), true);
        $this->assertStringContainsString('Accept: */*', $answer['head']);
        $this->assertStringContainsString('<title>A & B</title>', $answer['body']);
    }

    /**
     * An id that would leave its place in the address is never sent.
     *
     * @dataProvider ids
     * @param string $id
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ids')]
    public function test_ids(string $id): void {
        // Nothing listens there, so a request would end with status 0.
        $client = $this->client('http://127.0.0.1:1');
        $this->assertSame(404, $this->failure(fn() => $client->get_event($id))->status);
        $this->assertSame(404, $this->failure(fn() => $client->get_series_events($id))->status);
    }

    /**
     * Ids that are none.
     *
     * @return array[]
     */
    public static function ids(): array {
        return [
            'empty' => [''], 'another path' => ['../series'], 'backslash' => ['a\\b'], 'dots' => ['..'], 'space' => ['a b'],
            'line break' => ["a\nb"], 'too long' => [str_repeat('a', 129)],
        ];
    }

    /**
     * A certificate that nobody vouches for ends the connection before the password is sent.
     */
    public function test_unknown_certificate(): void {
        $file = make_request_directory() . '/server.pem';
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => '127.0.0.1'], $key);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 2), $certificate);
        openssl_pkey_export($key, $private);
        file_put_contents($file, $certificate . $private);
        $address = $this->start($file);
        $client = $this->client($address);
        // The files of Opencast can be on another server than its API.
        $files = str_replace('127.0.0.1', 'localhost', $address);
        $requests = [
            fn() => $client->get_version(),
            fn() => $client->download("$address/static/a.vtt"),
            fn() => $client->download("$files/static/a.vtt"),
        ];
        foreach ($requests as $request) {
            $e = $this->failure($request);
            $this->assertSame(0, $e->status);
            $this->assertStringContainsString('certificate', $e->debuginfo);
        }
    }

    /**
     * What can go wrong, and whether another try later can help.
     *
     * @dataProvider faults
     * @param string $path
     * @param int $status
     * @param string $error
     * @param bool $temporary
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('faults')]
    public function test_faults(string $path, int $status, string $error, bool $temporary): void {
        $client = $this->client($this->start() . $path);
        $start = microtime(true);
        $e = $this->failure(fn() => $client->get_event('a'));
        $this->assertLessThan(10, microtime(true) - $start);
        $this->assertSame([$status, $error, $temporary], [$e->status, $e->errorcode, $e->is_temporary()]);
    }

    /**
     * Servers that are not well.
     *
     * @return array[]
     */
    public static function faults(): array {
        return [
            'wrong password' => ['/login', 401, 'error_opencastrefused', false],
            'half an answer' => ['/cut', 0, 'error_opencastdown', true],
            'a page instead of data' => ['/page', 502, 'error_opencastdown', true],
            'no answer' => ['/silent', 0, 'error_opencastdown', true],
            'another address' => ['/elsewhere', 302, 'error_opencastdown', false],
        ];
    }

    /**
     * Files of the own server are read with the account, files of others without it, and none is read without a limit.
     */
    public function test_download(): void {
        $address = $this->start();
        $client = $this->client($address);
        $this->assertStringContainsString('Authorization: Basic', $client->download("$address/static/a.vtt"));
        $other = str_replace('127.0.0.1', 'localhost', $address);
        $this->assertStringNotContainsString('Authorization', $client->download("$other/static/a.vtt"));
        $this->assertSame(0, $this->failure(fn() => $client->download("$address/large"))->status);
        $this->assertSame(8000000, strlen($client->download("$address/large", 9000000)));
        // The signature of an address is a key, so it does not belong into a log.
        $e = $this->failure(fn() => $client->download("$address/login?signature=abcdef"));
        $this->assertStringNotContainsString('abcdef', $e->debuginfo);
    }

    /**
     * An address that Moodle blocks is a failure and not an empty answer.
     */
    public function test_blocked_address(): void {
        $client = $this->client($this->start());
        set_config('curlsecurityblockedhosts', '127.0.0.0/8');
        $e = $this->failure(fn() => $client->get_version());
        $this->assertDebuggingCalled();
        $this->assertSame(0, $e->status);
        $this->assertStringContainsString((new \core\files\curl_security_helper())->get_blocked_url_string(), $e->debuginfo);
    }
}
