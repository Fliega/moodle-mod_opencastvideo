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

namespace mod_opencastvideo\opencast;

/**
 * Settings of the connection to Opencast.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** Addresses are used as Opencast gives them. */
    public const SIGN_NONE = 'none';
    /** Moodle signs with the shared key. */
    public const SIGN_KEY = 'key';
    /** Opencast signs when it is asked for a video. */
    public const SIGN_API = 'api';

    /** @var string Address without a slash at the end */
    public readonly string $url;
    /** @var string */
    public readonly string $username;
    /** @var string */
    public readonly string $password;
    /** @var int Seconds */
    public readonly int $timeout;
    /** @var string */
    public readonly string $signing;
    /** @var string */
    public readonly string $keyid;
    /** @var string */
    public readonly string $secret;
    /** @var int Seconds a signed address can be opened */
    public readonly int $validity;
    /** @var bool */
    public readonly bool $bindip;

    /**
     * Reads the settings of the site.
     */
    public function __construct() {
        $config = get_config('mod_opencastvideo');
        $this->url = rtrim(trim((string) ($config->apiurl ?? '')), '/');
        $this->username = trim((string) ($config->apiusername ?? ''));
        $this->password = (string) ($config->apipassword ?? '');
        $this->timeout = max(3, min(60, (int) ($config->apitimeout ?? 10)));
        $signing = (string) ($config->signing ?? '');
        $this->signing = in_array($signing, [self::SIGN_KEY, self::SIGN_API], true) ? $signing : self::SIGN_NONE;
        $this->keyid = trim((string) ($config->signkeyid ?? ''));
        $this->secret = (string) ($config->signsecret ?? '');
        $this->validity = max(5 * MINSECS, min(DAYSECS, (int) ($config->signvalidity ?? 4 * HOURSECS)));
        $this->bindip = !empty($config->signbindip);
    }

    /**
     * Whether everything needed for a request is there.
     *
     * @return bool
     */
    public function is_complete(): bool {
        return $this->url !== '' && $this->username !== '' && $this->password !== '';
    }
}
