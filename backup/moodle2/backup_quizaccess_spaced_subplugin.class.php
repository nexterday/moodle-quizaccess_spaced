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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/backup_mod_quiz_access_subplugin.class.php');

/**
 * Puts the plan of a quiz into a backup, and with user data also the rounds of the people.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_quizaccess_spaced_subplugin extends backup_mod_quiz_access_subplugin {
    #[\Override]
    protected function define_quiz_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $settings = new backup_nested_element('spaced_settings', null, [
            'enabled', 'preset', 'distances', 'windowdays', 'startmode', 'startdate', 'adapt', 'missed', 'milestone',
            'reward', 'pauses', 'messages', 'calendar', 'timechanged',
        ]);
        $plan = new backup_nested_element('spaced_plan', ['id'], [
            'userid', 'state', 'rules', 'pausedsince', 'pausesused', 'timecreated',
        ]);
        $round = new backup_nested_element('spaced_round', ['id'], [
            'number', 'opens', 'closes', 'attemptid', 'state', 'timedone', 'pace', 'toldopen', 'toldclose',
        ]);
        $exempt = new backup_nested_element('spaced_exempt', ['id'], [
            'userid', 'groupid', 'reason', 'usermodified', 'timecreated',
        ]);

        $subplugin->add_child($wrapper);
        $wrapper->add_child($settings);
        $wrapper->add_child($plan);
        $plan->add_child($round);
        $wrapper->add_child($exempt);

        $settings->set_source_table('quizaccess_spaced', ['quizid' => backup::VAR_ACTIVITYID]);
        if ($this->get_setting_value('userinfo')) {
            $plan->set_source_table('quizaccess_spaced_plan', ['quizid' => backup::VAR_ACTIVITYID], 'id ASC');
            $round->set_source_table('quizaccess_spaced_round', ['planid' => backup::VAR_PARENTID], 'number ASC, id ASC');
            // The reason can say something about a person, so exemptions of groups count as user data too.
            $exempt->set_source_table('quizaccess_spaced_exempt', ['quizid' => backup::VAR_ACTIVITYID], 'id ASC');
            $plan->annotate_ids('user', 'userid');
            $exempt->annotate_ids('user', 'userid');
            $exempt->annotate_ids('user', 'usermodified');
            $exempt->annotate_ids('group', 'groupid');
        }
        return $subplugin;
    }
}
