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

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/restore_mod_quiz_access_subplugin.class.php');

use quizaccess_spaced\local\engine;
use quizaccess_spaced\local\exemption;
use quizaccess_spaced\local\plan;
use quizaccess_spaced\local\preset;
use quizaccess_spaced\local\settings;

/**
 * Brings the plan of a quiz back, and with user data also the rounds of the people.
 *
 * A backup is a file that anybody can edit, so nothing is taken over without a check.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_quizaccess_spaced_subplugin extends restore_mod_quiz_access_subplugin {
    /** @var int[] New id of a round => id of its attempt in the backup. Attempts are restored after the rounds. */
    private array $attempts = [];

    #[\Override]
    protected function define_quiz_subplugin_structure() {
        $paths = [new restore_path_element('spaced_settings', $this->get_pathfor('/spaced_settings'))];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('spaced_plan', $this->get_pathfor('/spaced_plan'));
            $paths[] = new restore_path_element('spaced_round', $this->get_pathfor('/spaced_plan/spaced_round'));
            $paths[] = new restore_path_element('spaced_exempt', $this->get_pathfor('/spaced_exempt'));
        }
        return $paths;
    }

    /**
     * Settings of the quiz.
     *
     * @param array $data
     */
    public function process_spaced_settings($data) {
        global $DB;
        $data = (object)$data;
        $date = (int)($data->startdate ?? 0);
        $settings = settings::from_values([
            'distances' => $data->distances ?? '',
            'window' => $data->windowdays ?? 0,
            'start' => $data->startmode ?? '',
            'date' => $date > 0 ? $this->apply_date_offset($date) : 0,
            'adapt' => $data->adapt ?? '',
            'missed' => $data->missed ?? '',
            'milestone' => $data->milestone ?? 0,
            'reward' => $data->reward ?? '',
            'pauses' => $data->pauses ?? 0,
        ]);
        $quizid = $this->get_new_parentid('quiz');
        if (!$settings || $DB->record_exists('quizaccess_spaced', ['quizid' => $quizid])) {
            return;
        }
        $DB->insert_record('quizaccess_spaced', [
            'quizid' => $quizid,
            'enabled' => empty($data->enabled) ? 0 : 1,
            'preset' => core_text::substr(clean_param($data->preset ?? '', PARAM_ALPHANUMEXT), 0, 20) ?: preset::OWN,
            'distances' => implode(',', $settings->distances),
            'windowdays' => $settings->window,
            'startmode' => $settings->start,
            'startdate' => $settings->date,
            'adapt' => $settings->adapt,
            'missed' => $settings->missed,
            'milestone' => $settings->milestone,
            'reward' => $settings->reward,
            'pauses' => $settings->pauses,
            'messages' => empty($data->messages) ? 0 : 1,
            'calendar' => empty($data->calendar) ? 0 : 1,
            'timechanged' => max(0, (int)($data->timechanged ?? 0)),
            'timemodified' => time(),
        ]);
    }

    /**
     * Plan of one person.
     *
     * @param array $data
     */
    public function process_spaced_plan($data) {
        global $DB;
        $data = (object)$data;
        $quizid = $this->get_new_parentid('quiz');
        $userid = $this->get_mappingid('user', $data->userid);
        $rules = settings::from_json((string)($data->rules ?? ''));
        $states = [plan::ACTIVE, plan::PAUSED, plan::DONE];
        $valid = $userid && $rules && in_array($data->state, $states, true);
        if (!$valid || $DB->record_exists('quizaccess_spaced_plan', ['quizid' => $quizid, 'userid' => $userid])) {
            $this->set_mapping('spaced_plan', $data->id, 0);
            return;
        }
        $id = $DB->insert_record('quizaccess_spaced_plan', [
            'quizid' => $quizid,
            'userid' => $userid,
            'state' => $data->state,
            'rules' => $rules->to_json(),
            'pausedsince' => max(0, (int)$data->pausedsince),
            'pausesused' => min(settings::MAX_PAUSES, max(0, (int)$data->pausesused)),
            'timecreated' => max(0, (int)$data->timecreated),
            'timemodified' => time(),
        ]);
        $this->set_mapping('spaced_plan', $data->id, $id);
    }

    /**
     * One round of a plan.
     *
     * @param array $data
     */
    public function process_spaced_round($data) {
        global $DB;
        $data = (object)$data;
        $planid = $this->get_new_parentid('spaced_plan');
        $states = [engine::NEXT, engine::DONE, engine::MISSED, engine::FORGIVEN, engine::SKIPPED];
        $number = (int)$data->number;
        if (
            !$planid || $number < 1 || !in_array($data->state, $states, true)
            || $DB->record_exists('quizaccess_spaced_round', ['planid' => $planid, 'number' => $number])
        ) {
            return;
        }
        $opens = max(0, (int)$data->opens);
        $id = $DB->insert_record('quizaccess_spaced_round', [
            'planid' => $planid,
            'number' => $number,
            'opens' => $opens,
            'closes' => max(0, (int)$data->closes),
            'state' => $data->state,
            'timedone' => max(0, (int)$data->timedone),
            'pace' => min(1000, max(0, (int)$data->pace)),
            // Nobody wants a message about a round that was open long before the restore.
            'toldopen' => $opens <= time() ? time() : 0,
            'toldclose' => $opens <= time() ? time() : 0,
        ]);
        if ($data->attemptid) {
            $this->attempts[$id] = (int)$data->attemptid;
        }
    }

    /**
     * An exemption of a person or a group.
     *
     * @param array $data
     */
    public function process_spaced_exempt($data) {
        global $DB;
        $data = (object)$data;
        $userid = $data->userid ? $this->get_mappingid('user', $data->userid) : null;
        $groupid = $data->groupid ? $this->get_mappingid('group', $data->groupid) : null;
        if ((bool)$userid === (bool)$groupid) {
            return;
        }
        $key = ['quizid' => $this->get_new_parentid('quiz'), 'userid' => $userid ?: null, 'groupid' => $groupid ?: null];
        if ($DB->record_exists(exemption::TABLE, $key)) {
            return;
        }
        $DB->insert_record(exemption::TABLE, $key + [
            'reason' => core_text::substr(clean_param($data->reason ?? '', PARAM_TEXT), 0, 255),
            'usermodified' => $this->get_mappingid('user', $data->usermodified) ?: 0,
            'timecreated' => max(0, (int)$data->timecreated),
        ]);
    }

    /**
     * Connect rounds and attempts, now that both are there. Only an attempt of the same person in this quiz counts.
     */
    public function after_execute_quiz() {
        global $DB;
        $sql = 'SELECT qa.id
                  FROM {quizaccess_spaced_round} r
                  JOIN {quizaccess_spaced_plan} p ON p.id = r.planid
                  JOIN {quiz_attempts} qa ON qa.quiz = p.quizid AND qa.userid = p.userid
                 WHERE r.id = :round AND qa.id = :attempt AND qa.preview = 0';
        foreach ($this->attempts as $roundid => $oldid) {
            $attemptid = $this->get_mappingid('quiz_attempt', $oldid);
            if ($attemptid && $DB->record_exists_sql($sql, ['round' => $roundid, 'attempt' => $attemptid])) {
                $DB->set_field('quizaccess_spaced_round', 'attemptid', $attemptid, ['id' => $roundid]);
            }
        }
    }
}
