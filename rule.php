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

use mod_quiz\form\preflight_check_form;
use mod_quiz\local\access_rule_base;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_spaced\local\gate;
use quizaccess_spaced\local\schedule;
use quizaccess_spaced\local\verdict;

/**
 * Opens the same quiz again in growing distances.
 *
 * Thin on purpose: it translates between the quiz and the classes in classes/local. The rule can only refuse.
 * Every other rule of the quiz, above all the limit of attempts, still has its own say.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_spaced extends access_rule_base {
    #[\Override]
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        return empty($quizobj->get_quiz()->spaced_enabled) ? null : new self($quizobj, $timenow);
    }

    /**
     * Ask the gate for the current person.
     *
     * @param int $numprevattempts
     * @param stdClass|false|null $lastattempt
     * @return verdict
     */
    private function ask(int $numprevattempts, $lastattempt): verdict {
        // An abandoned attempt has no finish time. Without the second value it would count from 1970 and open the gate at once.
        $last = $lastattempt ? ((int)$lastattempt->timefinish ?: (int)$lastattempt->timemodified) : 0;
        return gate::ask(
            schedule::parse($this->quiz->spaced_distances) ?? [],
            (int)$this->quiz->spaced_startdate,
            $numprevattempts,
            $last,
            $this->timenow,
            core_date::get_user_timezone_object(),
        );
    }

    /**
     * Whether another rule already refuses for good. Two messages would contradict each other then.
     *
     * @param int $numprevattempts
     * @return bool
     */
    private function others_have_closed(int $numprevattempts): bool {
        return ($this->quiz->attempts > 0 && $numprevattempts >= $this->quiz->attempts)
            || ($this->quiz->timeclose && $this->timenow > $this->quiz->timeclose);
    }

    /**
     * The sentence a person reads in front of the closed gate.
     *
     * @param verdict $verdict
     * @return string|false false when the gate is open
     */
    private function message(verdict $verdict) {
        if ($verdict->state === verdict::OPEN) {
            return false;
        }
        if ($verdict->state === verdict::DONE) {
            return get_string('alldone', 'quizaccess_spaced', $verdict->total);
        }
        $a = (object)[
            'round' => $verdict->round,
            'total' => $verdict->total,
            'date' => userdate($verdict->opens, get_string('strftimedaydate', 'langconfig')),
        ];
        return get_string($this->closes_before($verdict) ? 'nexttoolate' : 'nextround', 'quizaccess_spaced', $a);
    }

    /**
     * Whether the quiz itself closes before the next round opens.
     *
     * @param verdict $verdict
     * @return bool
     */
    private function closes_before(verdict $verdict): bool {
        return $this->quiz->timeclose && $verdict->opens >= $this->quiz->timeclose;
    }

    #[\Override]
    public function description() {
        $total = count(schedule::parse($this->quiz->spaced_distances) ?? []) + 1;
        return get_string('description', 'quizaccess_spaced', $total);
    }

    #[\Override]
    public function prevent_new_attempt($numprevattempts, $lastattempt) {
        if ($this->others_have_closed($numprevattempts)) {
            return false;
        }
        return $this->message($this->ask($numprevattempts, $lastattempt));
    }

    #[\Override]
    public function is_finished($numprevattempts, $lastattempt) {
        $verdict = $this->ask($numprevattempts, $lastattempt);
        return $verdict->state === verdict::DONE || ($verdict->state === verdict::WAIT && $this->closes_before($verdict));
    }

    /**
     * Moodle can prepare attempts before a quiz opens. For those it skips prevent_new_attempt(), so the first
     * round is checked a second time here. Running attempts are never touched.
     *
     * @param int|null $attemptid
     * @return string|false the reason to refuse
     */
    private function refuse_prepared(?int $attemptid) {
        global $DB;
        // Only a start date can keep the first round closed.
        if (!$attemptid || $this->timenow >= (int)$this->quiz->spaced_startdate || $this->quizobj->is_preview_user()) {
            return false;
        }
        $state = $DB->get_field('quiz_attempts', 'state', ['id' => $attemptid]);
        return $state === quiz_attempt::NOT_STARTED ? $this->message($this->ask(0, false)) : false;
    }

    #[\Override]
    public function is_preflight_check_required($attemptid) {
        return $this->refuse_prepared($attemptid) !== false;
    }

    #[\Override]
    public function add_preflight_check_form_fields(preflight_check_form $quizform, MoodleQuickForm $mform, $attemptid) {
        $mform->addElement('static', 'spaced_gate', '', s($this->refuse_prepared($attemptid)));
    }

    #[\Override]
    public function validate_preflight_check($data, $files, $errors, $attemptid) {
        if ($reason = $this->refuse_prepared($attemptid)) {
            $errors['spaced_gate'] = $reason;
        }
        return $errors;
    }

    #[\Override]
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        if (!has_capability('quizaccess/spaced:manage', $quizform->get_context())) {
            return;
        }
        $mform->addElement('selectyesno', 'spaced_enabled', get_string('enabled', 'quizaccess_spaced'));
        $mform->addHelpButton('spaced_enabled', 'enabled', 'quizaccess_spaced');
        $mform->setDefault('spaced_enabled', 0);

        $mform->addElement('text', 'spaced_distances', get_string('distances', 'quizaccess_spaced'), ['size' => 30]);
        $mform->addHelpButton('spaced_distances', 'distances', 'quizaccess_spaced');
        $mform->setType('spaced_distances', PARAM_RAW_TRIMMED);
        $mform->setDefault('spaced_distances', schedule::DEFAULT);
        $mform->hideIf('spaced_distances', 'spaced_enabled', 'eq', 0);

        $mform->addElement('date_selector', 'spaced_startdate', get_string('startdate', 'quizaccess_spaced'), ['optional' => true]);
        $mform->addHelpButton('spaced_startdate', 'startdate', 'quizaccess_spaced');
        $mform->hideIf('spaced_startdate', 'spaced_enabled', 'eq', 0);
    }

    #[\Override]
    public static function validate_settings_form_fields(array $errors, array $data, $files, mod_quiz_mod_form $quizform) {
        if (empty($data['spaced_enabled'])) {
            return $errors;
        }
        $distances = schedule::parse((string)($data['spaced_distances'] ?? ''));
        if ($distances === null) {
            $errors['spaced_distances'] = get_string('errordistances', 'quizaccess_spaced', (object)[
                'count' => schedule::MAX_DISTANCES,
                'days' => schedule::MAX_DAYS,
            ]);
            return $errors;
        }
        $needed = count($distances) + 1;
        if (!empty($data['attempts']) && $data['attempts'] < $needed) {
            $errors['spaced_distances'] = get_string('errorattempts', 'quizaccess_spaced', (object)[
                'needed' => $needed,
                'allowed' => (int)$data['attempts'],
            ]);
        }
        return $errors;
    }

    #[\Override]
    public static function save_settings($quiz) {
        global $DB;
        // Without the fields (no right to change them, web services, other plugins) the plan stays as it is.
        if (!isset($quiz->spaced_enabled)) {
            return;
        }
        $distances = schedule::parse((string)($quiz->spaced_distances ?? ''));
        if (!$quiz->spaced_enabled || $distances === null) {
            self::delete_settings($quiz);
            return;
        }
        $row = (object)[
            'quizid' => $quiz->id,
            'distances' => implode(',', $distances),
            'startdate' => max(0, (int)($quiz->spaced_startdate ?? 0)),
            'timemodified' => time(),
        ];
        if ($row->id = $DB->get_field('quizaccess_spaced', 'id', ['quizid' => $quiz->id])) {
            $DB->update_record('quizaccess_spaced', $row);
        } else {
            unset($row->id);
            $DB->insert_record('quizaccess_spaced', $row);
        }
    }

    #[\Override]
    public static function delete_settings($quiz) {
        global $DB;
        $DB->delete_records('quizaccess_spaced', ['quizid' => $quiz->id]);
    }

    #[\Override]
    public static function get_settings_sql($quizid) {
        return [
            // A quiz without a plan still gets distances, else the settings form would start with an empty field.
            'CASE WHEN spaced.id IS NULL THEN 0 ELSE 1 END AS spaced_enabled,
             COALESCE(spaced.distances, :spaceddefault) AS spaced_distances,
             COALESCE(spaced.startdate, 0) AS spaced_startdate',
            'LEFT JOIN {quizaccess_spaced} spaced ON spaced.quizid = quiz.id',
            ['spaceddefault' => schedule::DEFAULT],
        ];
    }
}
