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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for videos.
 *
 * @package    mod_opencastvideo
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_opencastvideo extends behat_base {
    /**
     * Uses the server of the tests.
     *
     * @Given the Opencast test server is connected
     */
    public function the_server_is_connected(): void {
        global $CFG;
        $settings = [
            'apiurl' => $CFG->wwwroot . '/mod/opencastvideo/tests/fixtures/opencast.php',
            'apiusername' => 'moodle',
            'apipassword' => 'secret',
        ];
        foreach ($settings as $name => $value) {
            set_config($name, $value, 'mod_opencastvideo');
        }
        // The server of the tests runs on this computer, and Moodle blocks such addresses.
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
    }

    /**
     * Allows the series of the test server in a course.
     *
     * @Given the Opencast series is used in course :shortname
     * @param string $shortname
     */
    public function the_series_is_used(string $shortname): void {
        $courseid = $this->get_course_id($shortname);
        \mod_opencastvideo\local\access::remember_series($courseid, 'series-algorithms', 'Algorithms & Data', 0);
    }

    /**
     * Starts the video and waits until it plays.
     *
     * @When I play the video
     */
    public function i_play_the_video(): void {
        $this->execute('behat_general::i_click_on', ['.ocv-play', 'css_element']);
        $this->wait_for_video('!v.paused && v.currentTime > 0.2', 'The video does not play');
    }

    /**
     * Waits until the video has passed a second.
     *
     * @When I wait until the video is at second :second
     * @param int $second
     */
    public function i_wait_for_second(int $second): void {
        // The video needs this time itself.
        $condition = "v.currentTime >= $second && v.currentTime < $second + 12";
        $this->wait_for_video($condition, "The video is not at second $second", $second);
    }

    /**
     * Whether the video stands still.
     *
     * @Then the video should be paused
     */
    public function the_video_should_be_paused(): void {
        $this->wait_for_video('v.paused', 'The video is not paused');
    }

    /**
     * Whether several streams are shown.
     *
     * @Then I should see :count streams of the video
     * @param int $count
     */
    public function i_should_see_streams(int $count): void {
        $script = "[...document.querySelectorAll('.ocv-player video')].filter((v) => v.videoWidth && v.offsetWidth > 50).length";
        $this->wait_for("$script === $count", "There are not $count streams");
    }

    /**
     * Chooses files for an upload.
     *
     * @When I choose the recording :name for the upload
     * @param string $name File in tests/fixtures/media
     */
    public function i_choose_the_recording(string $name): void {
        $field = $this->find('css', '[data-region="files"]');
        $field->attachFile(__DIR__ . '/../fixtures/media/' . $name);
        $this->wait_for_pending_js();
    }

    /**
     * Ends the session of a user, as after a long break.
     *
     * @When the session of :username ends during the video
     * @param string $username
     */
    public function the_session_ends(string $username): void {
        global $DB;
        \core\session\manager::destroy_user_sessions($DB->get_field('user', 'id', ['username' => $username], MUST_EXIST));
    }

    /**
     * Opens the address in a field that is shown once, without a login.
     *
     * @When I open the address in :region without a login
     * @param string $region
     */
    public function i_open_the_address(string $region): void {
        $url = $this->evaluate_script("document.querySelector('[data-region=\"$region\"] input').value");
        $this->getSession()->reset();
        $this->getSession()->visit($url);
    }

    /**
     * Shows the code for other pages in a page of its own.
     *
     * @When I open the page of the embed code
     */
    public function i_open_the_embed_code(): void {
        $code = $this->evaluate_script("document.querySelector('[data-action=\"copyembed\"]').dataset.code");
        preg_match('/src="([^"]+)"/', $code, $found);
        $this->getSession()->visit(html_entity_decode($found[1]));
        $this->wait_for_pending_js();
    }

    /**
     * Waits for a state of the first video that has been loaded.
     *
     * @param string $condition With "v" for the video
     * @param string $error
     * @param int $more Seconds to wait on top of the usual time
     */
    private function wait_for_video(string $condition, string $error, int $more = 0): void {
        $this->wait_for("[...document.querySelectorAll('.ocv-player video')].some((v) => $condition)", $error, $more);
    }

    /**
     * Waits for a condition.
     *
     * @param string $condition
     * @param string $error
     * @param int $more Seconds to wait on top of the usual time
     */
    private function wait_for(string $condition, string $error, int $more = 0): void {
        if (!$this->getSession()->wait((self::get_extended_timeout() + $more) * 1000, "($condition)")) {
            throw new ExpectationException($error, $this->getSession());
        }
        $this->wait_for_pending_js();
    }
}
