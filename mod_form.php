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
 * Form of the activity.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_opencastvideo\local\access;
use mod_opencastvideo\local\activity;
use mod_opencastvideo\local\library;
use mod_opencastvideo\local\retention;
use mod_opencastvideo\local\tokens;
use mod_opencastvideo\opencast\api_client;
use mod_opencastvideo\opencast\api_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Form of the activity. Only the name is needed, everything else has a value that works.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_opencastvideo_mod_form extends moodleform_mod {
    #[\Override]
    public function definition() {
        $mform = $this->_form;
        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->source_fields();
        $this->standard_intro_elements();
        $this->learning_fields();
        $this->retention_fields();
        $this->standard_grading_coursemodule_elements();
        $mform->setDefault('grade', 0);
        $mform->hideIf('modstandardgrade', 'displaymode', 'eq', activity::MODE_HUB);
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * What the activity shows.
     */
    private function source_fields(): void {
        $mform = $this->_form;
        if (!\core\di::get(api_client::class)->is_configured()) {
            $text = get_string('error_notconfigured', 'mod_opencastvideo');
            $mform->addElement('html', \core\output\html_writer::div($text, 'alert alert-warning', ['role' => 'alert']));
        }
        $modes = [];
        foreach ([activity::MODE_SINGLE, activity::MODE_SERIES, activity::MODE_HUB] as $mode) {
            $label = \core\output\html_writer::tag('strong', get_string("mode_$mode", 'mod_opencastvideo'))
                . \core\output\html_writer::tag('span', get_string("mode_{$mode}_text", 'mod_opencastvideo'));
            $modes[] = $mform->createElement('radio', 'displaymode', '', $label, $mode, ['class' => 'ocv-mode']);
        }
        $mform->addGroup(
            $modes,
            'displaymodegroup',
            get_string('displaymode', 'mod_opencastvideo'),
            '',
            false,
            ['class' => 'ocv-modes']
        );
        $mform->setDefault('displaymode', activity::MODE_SINGLE);
        $this->picker('oceventid', 'event', activity::MODE_SINGLE);
        $this->picker('ocseriesid', 'series', activity::MODE_SERIES);
    }

    /**
     * Field for finding a video or a series.
     *
     * @param string $name
     * @param string $type event or series
     * @param string $mode
     */
    private function picker(string $name, string $type, string $mode): void {
        $mform = $this->_form;
        $mform->addElement('autocomplete', $name, get_string("pick_$type", 'mod_opencastvideo'), [], [
            'ajax' => 'mod_opencastvideo/source',
            'data-courseid' => $this->get_course()->id,
            'data-type' => $type,
            'multiple' => false,
            'noselectionstring' => get_string('pick_later', 'mod_opencastvideo'),
            'placeholder' => get_string("pick_{$type}_placeholder", 'mod_opencastvideo'),
            'valuehtmlcallback' => static fn($id): string => s(self::source_title($type, (string) $id)),
        ]);
        $mform->setType($name, PARAM_RAW_TRIMMED);
        $mform->addHelpButton($name, "pick_$type", 'mod_opencastvideo');
        $mform->hideIf($name, 'displaymode', 'neq', $mode);
    }

    /**
     * Title of what was chosen.
     *
     * @param string $type
     * @param string $id
     * @return string
     */
    private static function source_title(string $type, string $id): string {
        global $DB;
        if ($id === '') {
            return get_string('pick_later', 'mod_opencastvideo');
        }
        if ($type === 'event') {
            return library::get_event($id)->title ?? $id;
        }
        $titles = $DB->get_fieldset_select('opencastvideo_series', 'title', 'ocseriesid = ?', [$id]);
        return $titles ? reset($titles) : $id;
    }

    /**
     * Tools for learners.
     */
    private function learning_fields(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'learning', get_string('learningtools', 'mod_opencastvideo'));
        $fields = ['enableqa', 'enablemoments', 'enablesilenceskip'];
        if (tokens::podcasts_allowed()) {
            $fields[] = 'enablepodcast';
        }
        foreach ($fields as $field) {
            $mform->addElement(
                'advcheckbox',
                $field,
                get_string($field, 'mod_opencastvideo'),
                get_string("{$field}_text", 'mod_opencastvideo')
            );
            $mform->setDefault($field, 1);
            $mform->hideIf($field, 'displaymode', 'eq', activity::MODE_HUB);
        }
    }

    /**
     * How long the recording stays.
     */
    private function retention_fields(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'retention', get_string('retention', 'mod_opencastvideo'));
        $days = max(0, (int) get_config('mod_opencastvideo', 'retentiondays'));
        $text = $days ? get_string(
            'retention_days',
            'mod_opencastvideo',
            $days
        ) : get_string('retention_never', 'mod_opencastvideo');
        $options = [retention::SITE_DEFAULT => get_string('retention_site', 'mod_opencastvideo', $text)];
        $options[0] = get_string('retention_never', 'mod_opencastvideo');
        foreach ([30, 90, 180, 365, 730, 1825] as $choice) {
            $options[$choice] = get_string('retention_days', 'mod_opencastvideo', $choice);
        }
        $own = (int) ($this->current->retentiondays ?? retention::SITE_DEFAULT);
        $options[$own] ??= get_string('retention_days', 'mod_opencastvideo', $own);
        $mform->addElement('select', 'retentiondays', get_string('retentiondays', 'mod_opencastvideo'), $options);
        $mform->setDefault('retentiondays', retention::SITE_DEFAULT);
        $mform->addHelpButton('retentiondays', 'retentiondays', 'mod_opencastvideo');
        $mform->hideIf('retentiondays', 'displaymode', 'eq', activity::MODE_HUB);
    }

    #[\Override]
    public function add_completion_rules() {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $group = [
            $mform->createElement(
                'checkbox',
                'completionwatchenabled' . $suffix,
                '',
                get_string('completionwatch', 'mod_opencastvideo')
            ),
            $mform->createElement('text', 'completionwatchpct' . $suffix, get_string('percent', 'grades'), ['size' => 3]),
            $mform->createElement('static', 'completionwatchunit' . $suffix, '', '%'),
        ];
        $mform->addGroup($group, 'completionwatchgroup' . $suffix, '', ' ', false);
        $mform->setType('completionwatchpct' . $suffix, PARAM_INT);
        $mform->setDefault('completionwatchpct' . $suffix, 85);
        $mform->hideIf('completionwatchpct' . $suffix, 'completionwatchenabled' . $suffix, 'notchecked');
        return ['completionwatchgroup' . $suffix];
    }

    #[\Override]
    public function completion_rule_enabled($data) {
        $suffix = $this->get_suffix();
        return !empty($data['completionwatchenabled' . $suffix]) && (int) $data['completionwatchpct' . $suffix] > 0;
    }

    #[\Override]
    public function data_preprocessing(&$defaults) {
        parent::data_preprocessing($defaults);
        $suffix = $this->get_suffix();
        $percent = (int) ($defaults['completionwatchpct' . $suffix] ?? 0);
        $defaults['completionwatchenabled' . $suffix] = $percent > 0 ? 1 : 0;
        if (!$percent) {
            $defaults['completionwatchpct' . $suffix] = 85;
        }
    }

    #[\Override]
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (!empty($data->completionunlocked)) {
            $automatic = (int) ($data->{'completion' . $suffix} ?? 0) === COMPLETION_TRACKING_AUTOMATIC;
            if (!$automatic || empty($data->{'completionwatchenabled' . $suffix})) {
                $data->{'completionwatchpct' . $suffix} = 0;
            }
        }
    }

    #[\Override]
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);
        $suffix = $this->get_suffix();
        if (!empty($data['completionwatchenabled' . $suffix])) {
            $percent = (int) $data['completionwatchpct' . $suffix];
            if ($percent < 1 || $percent > 100) {
                $errors['completionwatchgroup' . $suffix] = get_string('error_percent', 'mod_opencastvideo');
            }
        }
        if ((int) ($data['grade'] ?? 0) < 0) {
            $errors['grade'] = get_string('error_scale', 'mod_opencastvideo');
        }
        $access = new access((int) $this->get_course()->id, (int) $USER->id);
        $mode = $data['displaymode'] ?? '';
        try {
            $single = $mode === activity::MODE_SINGLE && $this->is_new($data, 'oceventid');
            if ($single && !$access->can_use_event($data['oceventid'])) {
                $errors['oceventid'] = get_string('error_noaccess', 'mod_opencastvideo');
            }
            $series = $mode === activity::MODE_SERIES && $this->is_new($data, 'ocseriesid');
            if ($series && !$access->can_use_series($data['ocseriesid'])) {
                $errors['ocseriesid'] = get_string('error_noaccess', 'mod_opencastvideo');
            }
        } catch (api_exception $e) {
            $errors['displaymodegroup'] = $e->getMessage();
        }
        return $errors;
    }

    /**
     * Whether another source was chosen. One that was there already stays, also when somebody else edits the activity.
     *
     * @param array $data
     * @param string $field
     * @return bool
     */
    private function is_new(array $data, string $field): bool {
        $value = trim((string) ($data[$field] ?? ''));
        return $value !== '' && $value !== (string) ($this->current->$field ?? '');
    }
}
