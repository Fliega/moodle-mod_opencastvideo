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
 * What a backup of an activity holds. The recordings stay in Opencast, the backup has their ids only.
 *
 * @package    mod_opencastvideo
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_opencastvideo_activity_structure_step extends backup_activity_structure_step {
    #[\Override]
    protected function define_structure() {
        $people = $this->get_setting_value('userinfo');
        $root = new backup_nested_element('opencastvideo', ['id'], [
            'name', 'intro', 'introformat', 'displaymode', 'oceventid', 'ocseriesid', 'grade', 'completionwatchpct',
            'enablepodcast', 'enablesilenceskip', 'enableqa', 'enablemoments', 'retentiondays', 'timecreated', 'timemodified',
        ]);
        $entry = ['userid', 'oceventid', 'parentid', 'type', 'seconds', 'content', 'options', 'resolved', 'timecreated',
            'timemodified'];
        $vote = ['userid', 'choice', 'timecreated'];
        $chapter = $this->add_list($root, 'chapter', ['oceventid', 'title', 'startseconds', 'timemodified']);
        $text = $this->add_list($root, 'aitext', ['oceventid', 'type', 'lang', 'provider', 'content', 'published', 'usermodified',
            'timecreated', 'timemodified']);
        $poll = $this->add_list($root, 'poll', $entry);
        $answer = $this->add_list($poll, 'answer', $vote);
        $note = $this->add_list($root, 'note', ['userid', 'oceventid', 'seconds', 'content', 'hasimage', 'timecreated',
            'timemodified']);
        $row = $this->add_list($root, 'progressrow', ['userid', 'oceventid', 'lastposition', 'percentwatched', 'segments',
            'timecreated', 'timemodified']);
        $post = $this->add_list($root, 'post', $entry);
        $support = $this->add_list($post, 'support', $vote);

        $own = ['opencastvideoid' => backup::VAR_PARENTID];
        $root->set_source_table('opencastvideo', ['id' => backup::VAR_ACTIVITYID]);
        $chapter->set_source_table('opencastvideo_chapters', $own, 'id');
        $text->set_source_table('opencastvideo_aicache', $own + ['status' => backup_helper::is_sqlparam('ready')], 'id');
        $poll->set_source_table('opencastvideo_interactions', $own + ['type' => backup_helper::is_sqlparam('poll')], 'id');
        if ($people) {
            $answer->set_source_table('opencastvideo_votes', ['interactionid' => backup::VAR_PARENTID], 'id');
            $note->set_source_table('opencastvideo_notes', $own, 'id');
            $row->set_source_table('opencastvideo_analytics', $own, 'id');
            // Replies come after their question, because their id is higher.
            $post->set_source_sql(
                "SELECT * FROM {opencastvideo_interactions} WHERE opencastvideoid = ? AND type <> 'poll' ORDER BY id",
                [backup::VAR_PARENTID]
            );
            $support->set_source_table('opencastvideo_votes', ['interactionid' => backup::VAR_PARENTID], 'id');
        }
        foreach ([$poll, $answer, $note, $row, $post, $support] as $element) {
            $element->annotate_ids('user', 'userid');
        }
        $text->annotate_ids('user', 'usermodified');
        $root->annotate_ids('scale', 'grade');
        $root->annotate_files('mod_opencastvideo', 'intro', null);
        $note->annotate_files('mod_opencastvideo', 'note', 'id');
        return $this->prepare_activity_structure($root);
    }

    /**
     * Adds a list with elements to an element.
     *
     * @param backup_nested_element $parent
     * @param string $name
     * @param string[] $fields
     * @return backup_nested_element Element of the list
     */
    private function add_list(backup_nested_element $parent, string $name, array $fields): backup_nested_element {
        $list = new backup_nested_element("{$name}s");
        $element = new backup_nested_element($name, ['id'], $fields);
        $parent->add_child($list);
        $list->add_child($element);
        return $element;
    }
}
