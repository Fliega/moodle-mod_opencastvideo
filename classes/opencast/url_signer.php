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
 * Signs addresses of videos and images, so that they open for a short time only.
 *
 * Opencast calls this stream security. The policy names the address and the time it ends, and the signature is an
 * HMAC-SHA256 of the policy.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class url_signer {
    /**
     * Signer with the settings of the site.
     *
     * @param config $config
     */
    public function __construct(
        /** @var config */
        private readonly config $config
    ) {
    }

    /**
     * Signs an address, unless signing is off or Opencast has signed it.
     *
     * @param string $url
     * @param string|null $ip Address of the client, null for the present one
     * @return string
     */
    public function sign(string $url, ?string $ip = null): string {
        if ($url === '' || $this->config->signing !== config::SIGN_KEY || $this->config->secret === '') {
            return $url;
        }
        $ends = \core\di::get(\core\clock::class)->time() + $this->config->validity;
        $ip = $this->config->bindip ? ($ip ?? getremoteaddr('')) : '';
        return self::build($url, $this->config->keyid, $this->config->secret, $ends, $ip);
    }

    /**
     * Builds the signed address.
     *
     * @param string $url
     * @param string $keyid
     * @param string $secret
     * @param int $ends Unix time
     * @param string $ip Empty for any client
     * @return string
     */
    public static function build(string $url, string $keyid, string $secret, int $ends, string $ip = ''): string {
        $condition = ['DateLessThan' => $ends * 1000];
        if ($ip !== '') {
            $condition['IpAddress'] = $ip;
        }
        $policy = json_encode(
            ['Statement' => ['Condition' => $condition, 'Resource' => $url]],
            JSON_THROW_ON_ERROR
        );
        $encoded = rtrim(strtr(base64_encode($policy), '+/', '-_'), '=');
        $query = http_build_query([
            'policy' => $encoded,
            'keyId' => $keyid,
            'signature' => hash_hmac('sha256', $policy, $secret),
        ], '', '&');
        return $url . (str_contains($url, '?') ? '&' : '?') . $query;
    }
}
