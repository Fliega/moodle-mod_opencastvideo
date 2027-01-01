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

namespace mod_opencastvideo\ai;

/**
 * Uses a server with the chat interface of OpenAI, such as Ollama or vLLM in the own institution.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class openai_provider extends prompting_provider {
    /** Seconds for one answer. Local models are slow. */
    private const TIMEOUT = 300;
    /** Longest answer. Without a limit, a small model can repeat a word until the time is over. */
    private const MAX_TOKENS = 3000;

    #[\Override]
    public function is_enabled(): bool {
        return $this->address() !== '' && $this->model() !== '';
    }

    #[\Override]
    public function get_name(): string {
        return $this->model();
    }

    /**
     * Address of the service.
     *
     * @return string
     */
    private function address(): string {
        $url = rtrim(trim((string) get_config('mod_opencastvideo', 'aiurl')), '/');
        return $url === '' || str_ends_with($url, '/chat/completions') ? $url : $url . '/chat/completions';
    }

    /**
     * Name of the model.
     *
     * @return string
     */
    private function model(): string {
        return trim((string) get_config('mod_opencastvideo', 'aimodel'));
    }

    #[\Override]
    protected function complete(string $task, string $material): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setHeader(['Content-Type: application/json']);
        $key = trim((string) get_config('mod_opencastvideo', 'aikey'));
        if ($key !== '') {
            $curl->setHeader(['Authorization: Bearer ' . $key]);
        }
        $body = json_encode([
            'model' => $this->model(),
            'messages' => [['role' => 'system', 'content' => $task], ['role' => 'user', 'content' => $material]],
            'temperature' => 0.2,
            'max_tokens' => self::MAX_TOKENS,
            'stream' => false,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $answer = $curl->post($this->address(), $body, [
            // Moodle does not check certificates by itself, and this request carries the key of the service.
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
            'CURLOPT_CONNECTTIMEOUT' => 10,
            'CURLOPT_TIMEOUT' => self::TIMEOUT,
            'CURLOPT_FOLLOWLOCATION' => false,
        ]);
        $status = $curl->get_errno() ? 0 : (int) ($curl->get_info()['http_code'] ?? 0);
        $text = json_decode((string) $answer, true)['choices'][0]['message']['content'] ?? null;
        if ($status !== 200 || !is_string($text)) {
            $reason = "$status $curl->error " . \core_text::substr(strip_tags((string) $answer), 0, 300);
            throw new \moodle_exception('error_ai', 'mod_opencastvideo', '', null, $reason);
        }
        // Some models write down their thoughts first.
        return trim(preg_replace('/<think>.*?<\/think>/su', '', $text));
    }
}
