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

/**
 * Settings of the site.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\retention;
use mod_opencastvideo\opencast\config;

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $component = 'mod_opencastvideo';
    $text = static fn(string $key): \core\lang_string => new \core\lang_string($key, $component);
    $heading = static function (string $name) use ($settings, $component, $text): void {
        $settings->add(new admin_setting_heading("$component/{$name}heading", $text("set_$name"), $text("set_{$name}_desc")));
    };
    $add = static function (string $class, string $name, ...$rest) use ($settings, $component, $text): void {
        $settings->add(new $class("$component/$name", $text("set_$name"), $text("set_{$name}_desc"), ...$rest));
    };

    $link = \core\output\html_writer::link(
        new \core\url('/mod/opencastvideo/check.php'),
        get_string('check_open', $component),
        ['class' => 'btn btn-secondary']
    );
    $settings->add(new admin_setting_heading(
        "$component/connectionheading",
        $text('set_connection'),
        get_string('set_connection_desc', $component) . \core\output\html_writer::div($link, 'mt-2')
    ));
    $add('admin_setting_configtext', 'apiurl', '', PARAM_URL, 60);
    $add('admin_setting_configtext', 'apiusername', '', PARAM_RAW_TRIMMED);
    $add('admin_setting_configpasswordunmask', 'apipassword', '');
    $add('admin_setting_configtext', 'apitimeout', 10, PARAM_INT, 5);

    $heading('protection');
    $add('admin_setting_configselect', 'signing', config::SIGN_NONE, [
        config::SIGN_NONE => $text('signing_none'),
        config::SIGN_KEY => $text('signing_key'),
        config::SIGN_API => $text('signing_api'),
    ]);
    $add('admin_setting_configtext', 'signkeyid', '', PARAM_RAW_TRIMMED);
    $add('admin_setting_configpasswordunmask', 'signsecret', '');
    $add('admin_setting_configduration', 'signvalidity', 4 * HOURSECS, HOURSECS);
    $add('admin_setting_configcheckbox', 'signbindip', 0);
    foreach (['signkeyid', 'signsecret', 'signvalidity', 'signbindip'] as $name) {
        $settings->hide_if("$component/$name", "$component/signing", 'neq', config::SIGN_KEY);
    }

    $heading('playback');
    $add('admin_setting_configtext', 'channels', 'engage-player, api', PARAM_RAW_TRIMMED, 40);
    $add('admin_setting_configcheckbox', 'preferhls', 1);
    $add('admin_setting_configtext', 'userrole', '', PARAM_RAW_TRIMMED, 40);

    $heading('sharing');
    $add('admin_setting_configcheckbox', 'podcasts', 1);
    $add('admin_setting_configcheckbox', 'guestlinks', 0);
    $add('admin_setting_configtext', 'guestmaxdays', 30, PARAM_INT, 5);
    $settings->hide_if("$component/guestmaxdays", "$component/guestlinks", 'notchecked');

    $heading('uploads');
    $add('admin_setting_configtext', 'maxuploadsize', 4, PARAM_INT, 5);
    $add('admin_setting_configtext', 'workflow', 'schedule-and-upload', PARAM_RAW_TRIMMED, 40);
    $add('admin_setting_configtext', 'workflows', '', PARAM_RAW_TRIMMED, 40);
    $add('admin_setting_configtext', 'joinworkflow', '', PARAM_RAW_TRIMMED, 40);

    $heading('retention');
    $add('admin_setting_configtext', 'retentiondays', 0, PARAM_INT, 5);
    $add('admin_setting_configselect', 'retentionaction', retention::ACTION_HIDE, [
        retention::ACTION_HIDE => $text('retentionaction_hide'),
        retention::ACTION_RETRACT => $text('retentionaction_retract'),
    ]);
    $add('admin_setting_configtext', 'retractworkflow', 'retract', PARAM_RAW_TRIMMED, 40);
    $settings->hide_if("$component/retractworkflow", "$component/retentionaction", 'neq', retention::ACTION_RETRACT);

    $heading('ai');
    $add('admin_setting_configselect', 'aiprovider', '', [
        '' => $text('ai_off'),
        'core' => $text('ai_core'),
        'openai' => $text('ai_openai'),
    ]);
    $add('admin_setting_configtext', 'aiurl', '', PARAM_URL, 60);
    $add('admin_setting_configtext', 'aimodel', '', PARAM_RAW_TRIMMED, 40);
    $add('admin_setting_configpasswordunmask', 'aikey', '');
    foreach (['aiurl', 'aimodel', 'aikey'] as $name) {
        $settings->hide_if("$component/$name", "$component/aiprovider", 'neq', 'openai');
    }
    $add('admin_setting_configtext', 'aipartsize', 12000, PARAM_INT, 8);
    $settings->hide_if("$component/aipartsize", "$component/aiprovider", 'eq', '');
}
