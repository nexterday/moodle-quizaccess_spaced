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
use quizaccess_spaced\local\exemption;
use quizaccess_spaced\local\plan;
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\preset;
use quizaccess_spaced\local\schedule;
use quizaccess_spaced\local\settings;
use quizaccess_spaced\local\verdict;
use quizaccess_spaced\output\panel;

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
    /** @var plan|null Plan of the current person, read once per page. */
    private ?plan $plan = null;
    /** @var bool|null Whether the current person is exempt, read once per page. */
    private ?bool $exempt = null;

    #[\Override]
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        return settings::from_quiz($quizobj->get_quiz()) ? new self($quizobj, $timenow) : null;
    }

    /**
     * The plan of the current person, brought up to date.
     *
     * @return plan
     */
    private function plan(): plan {
        global $USER;
        return $this->plan ??= planner::current($this->quiz, $USER, $this->timenow);
    }

    /**
     * Whether the current person works in rounds. Teachers look at the quiz at any time and get no plan.
     *
     * @return bool
     */
    private function takes_part(): bool {
        return !$this->quizobj->is_preview_user() && has_capability('mod/quiz:attempt', $this->quizobj->get_context())
            && !$this->is_exempt();
    }

    /**
     * Whether staff let the current person through.
     *
     * @return bool
     */
    private function is_exempt(): bool {
        global $USER;
        return $this->exempt ??= exemption::applies($this->quiz->id, $USER->id);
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
        if ($verdict->state === verdict::PAUSED) {
            return get_string('ispaused', 'quizaccess_spaced');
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
        global $PAGE;
        if (!$this->takes_part()) {
            return $this->description_for_staff();
        }
        $link = new moodle_url('/mod/quiz/accessrule/spaced/rounds.php', ['id' => $this->quizobj->get_cmid()]);
        $panel = new panel($this->plan(), $this->timenow, core_date::get_user_timezone_object(), $link);
        if (WS_SERVER) {
            return $panel->sentence();
        }
        $output = $PAGE->get_renderer('core');
        return $output->render_from_template('quizaccess_spaced/panel', $panel->export_for_template($output));
    }

    /**
     * The plan in words, and what does not go well with it.
     *
     * @return string
     */
    private function description_for_staff(): string {
        global $DB;
        $settings = settings::from_quiz($this->quiz);
        $lines = [get_string('description', 'quizaccess_spaced', (object)[
            'total' => $settings->total(),
            'distances' => implode(', ', $settings->distances),
        ])];
        $context = $this->quizobj->get_context();
        if (!$this->quizobj->is_preview_user() && $this->is_exempt()) {
            $lines[] = get_string('youareexempt', 'quizaccess_spaced');
        }
        if ($this->quizobj->is_preview_user()) {
            if ($this->quiz->grademethod == QUIZ_ATTEMPTLAST) {
                $lines[] = get_string('hintgrademethod', 'quizaccess_spaced');
            }
            $random = ['usingcontextid' => $context->id, 'component' => 'mod_quiz', 'questionarea' => 'slot'];
            if (!$DB->record_exists('question_set_references', $random)) {
                $lines[] = get_string('hintrandom', 'quizaccess_spaced');
            }
        }
        $text = implode(WS_SERVER ? ' ' : html_writer::empty_tag('br'), array_map('s', $lines));
        if (!WS_SERVER && has_capability('quizaccess/spaced:viewreport', $context)) {
            $url = new moodle_url('/mod/quiz/accessrule/spaced/report.php', ['id' => $this->quizobj->get_cmid()]);
            $text .= html_writer::empty_tag('br') . html_writer::link($url, get_string('report', 'quizaccess_spaced'));
        }
        return $text;
    }

    #[\Override]
    public function prevent_new_attempt($numprevattempts, $lastattempt) {
        if (!$this->takes_part() || $this->others_have_closed($numprevattempts)) {
            return false;
        }
        return $this->message($this->plan()->verdict($this->timenow));
    }

    #[\Override]
    public function is_finished($numprevattempts, $lastattempt) {
        if (!$this->takes_part()) {
            return false;
        }
        $verdict = $this->plan()->verdict($this->timenow);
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
        // In a personal plan the first round is always open.
        if (!$attemptid || !settings::from_quiz($this->quiz)->is_fixed() || !$this->takes_part()) {
            return false;
        }
        $state = $DB->get_field('quiz_attempts', 'state', ['id' => $attemptid]);
        return $state === quiz_attempt::NOT_STARTED ? $this->message($this->plan()->verdict($this->timenow)) : false;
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
        $text = fn(string $key, $a = null) => get_string($key, 'quizaccess_spaced', $a);
        $mform->addElement('selectyesno', 'spaced_enabled', $text('enabled'));
        $mform->addHelpButton('spaced_enabled', 'enabled', 'quizaccess_spaced');
        $mform->setDefault('spaced_enabled', 0);

        $mform->addElement('select', 'spaced_preset', $text('preset'), preset::menu());
        $mform->addHelpButton('spaced_preset', 'preset', 'quizaccess_spaced');
        $mform->setDefault('spaced_preset', array_key_first(preset::all()));

        $mform->addElement('text', 'spaced_distances', $text('distances'), ['size' => 30]);
        $mform->addHelpButton('spaced_distances', 'distances', 'quizaccess_spaced');
        $mform->setType('spaced_distances', PARAM_RAW_TRIMMED);
        $mform->setDefault('spaced_distances', schedule::DEFAULT);
        $mform->hideIf('spaced_distances', 'spaced_preset', 'neq', preset::OWN);

        $mform->addElement('text', 'spaced_windowdays', $text('windowdays'), ['size' => 5]);
        $mform->addHelpButton('spaced_windowdays', 'windowdays', 'quizaccess_spaced');
        $mform->setType('spaced_windowdays', PARAM_RAW_TRIMMED);
        $mform->setDefault('spaced_windowdays', 0);
        $mform->hideIf('spaced_windowdays', 'spaced_preset', 'neq', preset::OWN);

        $menus = [
            'adapt' => settings::ADAPT,
            'missed' => settings::missed_options(),
            'milestone' => [0, 2, 3, 4, 5, 10],
            'reward' => settings::REWARD,
            'pauses' => [0, 1, 2, 3, 5, 10],
        ];
        foreach ($menus as $field => $options) {
            $names = [];
            foreach ($options as $option) {
                $names[$option] = is_int($option) && $option ? $option : $text($field . '_' . $option);
            }
            $mform->addElement('select', "spaced_$field", $text($field), $names);
            $mform->addHelpButton("spaced_$field", $field, 'quizaccess_spaced');
            $mform->setDefault("spaced_$field", preset::defaults()[$field]);
            $mform->setAdvanced("spaced_$field");
            $mform->hideIf("spaced_$field", 'spaced_preset', 'neq', preset::OWN);
        }
        $mform->hideIf('spaced_reward', 'spaced_milestone', 'eq', 0);

        $starts = [];
        foreach (settings::starts() as $start) {
            $starts[$start] = $text('start_' . $start);
        }
        $mform->addElement('select', 'spaced_startmode', $text('startmode'), $starts);
        $mform->addHelpButton('spaced_startmode', 'startmode', 'quizaccess_spaced');
        $mform->setDefault('spaced_startmode', settings::START_ATTEMPT);
        $mform->hideIf('spaced_startmode', 'spaced_preset', 'eq', 'exam');

        foreach (['messages', 'calendar'] as $field) {
            $mform->addElement('selectyesno', "spaced_$field", $text($field));
            $mform->addHelpButton("spaced_$field", $field, 'quizaccess_spaced');
            $mform->setDefault("spaced_$field", 1);
            $mform->setAdvanced("spaced_$field");
        }

        // Two fields for one date: a field can only be hidden by one reason at a time, and the preset decides too.
        $mform->addElement('date_selector', 'spaced_startdate', $text('startdate'));
        $mform->addHelpButton('spaced_startdate', 'startdate', 'quizaccess_spaced');
        $mform->hideIf('spaced_startdate', 'spaced_preset', 'eq', 'exam');
        $mform->hideIf('spaced_startdate', 'spaced_startmode', 'eq', settings::START_ATTEMPT);
        $mform->hideIf('spaced_startdate', 'spaced_startmode', 'eq', settings::START_PASS);
        $mform->addElement('date_selector', 'spaced_examdate', $text('examdate'));
        $mform->hideIf('spaced_examdate', 'spaced_preset', 'neq', 'exam');

        $fields = ['preset', 'distances', 'windowdays', 'startmode', 'startdate', 'examdate', 'messages', 'calendar'];
        array_push($fields, ...array_keys($menus));
        $quizid = (int)($quizform->get_instance() ?: 0);
        if ($quizid && $active = planner::count_active($quizid)) {
            $mform->addElement('advcheckbox', 'spaced_everybody', $text('everybody'), $text('everybody_label', $active));
            $mform->addHelpButton('spaced_everybody', 'everybody', 'quizaccess_spaced');
            $fields[] = 'everybody';
        }
        foreach ($fields as $field) {
            $mform->hideIf("spaced_$field", 'spaced_enabled', 'eq', 0);
        }
    }

    /**
     * Turn the fields of the form into the values that are stored. A preset wins over the fields it hides.
     *
     * @param array $data
     * @return array field => value, not checked yet
     */
    private static function values(array $data): array {
        $name = (string)($data['spaced_preset'] ?? preset::OWN);
        $preset = preset::all()[$name] ?? [];
        $values = $preset + [
            'preset' => $preset ? $name : preset::OWN,
            'distances' => (string)($data['spaced_distances'] ?? ''),
            'windowdays' => $data['spaced_windowdays'] ?? 0,
            'startmode' => (string)($data['spaced_startmode'] ?? settings::START_ATTEMPT),
        ];
        foreach (preset::defaults() as $field => $default) {
            $values[$field] ??= $data["spaced_$field"] ?? $default;
        }
        $exam = isset($preset['startmode']) && $preset['startmode'] === settings::START_EXAM;
        // Only the form knows the second field, a restored or generated quiz has one date.
        $values['startdate'] = (int)($exam && isset($data['spaced_examdate'])
            ? $data['spaced_examdate'] : ($data['spaced_startdate'] ?? 0));
        return $values;
    }

    /**
     * Check the values together.
     *
     * @param array $values
     * @return settings|null
     */
    private static function check(array $values): ?settings {
        return settings::from_values([
            'distances' => $values['distances'],
            'window' => $values['windowdays'],
            'start' => $values['startmode'],
            'date' => $values['startdate'],
        ] + $values);
    }

    #[\Override]
    public static function validate_settings_form_fields(array $errors, array $data, $files, mod_quiz_mod_form $quizform) {
        if (empty($data['spaced_enabled'])) {
            return $errors;
        }
        $values = self::values($data);
        $limits = (object)['count' => schedule::MAX_DISTANCES, 'days' => schedule::MAX_DAYS];
        if (schedule::parse($values['distances']) === null) {
            $errors['spaced_distances'] = get_string('errordistances', 'quizaccess_spaced', $limits);
        }
        if (!preg_match('/^\d{1,4}$/', (string)$values['windowdays']) || $values['windowdays'] > schedule::MAX_DAYS) {
            $errors['spaced_windowdays'] = get_string('errorwindow', 'quizaccess_spaced', $limits);
        }
        if ($values['startmode'] === settings::START_PASS && !unformat_float($data['gradepass'] ?? 0)) {
            $errors['spaced_startmode'] = get_string('errorpass', 'quizaccess_spaced');
        }
        $settings = self::check($values);
        if ($settings && !empty($data['attempts']) && $data['attempts'] < $settings->attempts_needed()) {
            $errors['spaced_preset'] = get_string('errorattempts', 'quizaccess_spaced', (object)[
                'needed' => $settings->attempts_needed(),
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
        $old = $DB->get_record('quizaccess_spaced', ['quizid' => $quiz->id]) ?: null;
        // A field that is missing keeps its stored value.
        $stored = [];
        foreach ($old ? (array)$old : [] as $field => $value) {
            $stored["spaced_$field"] = $value;
        }
        $values = self::values((array)$quiz + (isset($quiz->spaced_distances) ? ['spaced_preset' => preset::OWN] : []) + $stored);
        $settings = $quiz->spaced_enabled ? self::check($values) : null;
        $now = \core\di::get(\core\clock::class)->time();
        if (!$settings) {
            // The dates of the people are kept, in case the rule is switched on again.
            if ($old && $old->enabled) {
                $DB->update_record('quizaccess_spaced', ['id' => $old->id, 'enabled' => 0, 'timechanged' => $now]);
            }
            return;
        }
        $row = (object)[
            'quizid' => $quiz->id,
            'enabled' => 1,
            'preset' => $values['preset'],
            'distances' => implode(',', $settings->distances),
            'windowdays' => $settings->window,
            'startmode' => $settings->start,
            'startdate' => $settings->date,
            'adapt' => $settings->adapt,
            'missed' => $settings->missed,
            'milestone' => $settings->milestone,
            'reward' => $settings->reward,
            'pauses' => $settings->pauses,
            'messages' => (int)($quiz->spaced_messages ?? $old->messages ?? 1),
            'calendar' => (int)($quiz->spaced_calendar ?? $old->calendar ?? 1),
            'timemodified' => $now,
        ];
        $wasoff = !$old || !$old->enabled;
        if ($wasoff) {
            $row->timechanged = $now;
        }
        if (!$old) {
            $DB->insert_record('quizaccess_spaced', $row);
            return;
        }
        $row->id = $old->id;
        $DB->update_record('quizaccess_spaced', $row);
        $fields = ['distances', 'windowdays', 'startmode', 'startdate', ...array_keys(preset::defaults())];
        $everybody = !empty($quiz->spaced_everybody);
        if ($wasoff || $everybody || array_diff_assoc(array_intersect_key((array)$row, array_flip($fields)), (array)$old)) {
            planner::rules_changed($quiz->id, $settings, $everybody, $wasoff);
        }
    }

    #[\Override]
    public static function delete_settings($quiz) {
        global $DB;
        planner::delete_quiz($quiz->id);
        $DB->delete_records(exemption::TABLE, ['quizid' => $quiz->id]);
        $DB->delete_records('quizaccess_spaced', ['quizid' => $quiz->id]);
    }

    #[\Override]
    public static function get_extra_settings($quizid) {
        global $DB;
        // The site has taken a plan away: the quiz keeps its days, as an own plan.
        $name = $DB->get_field('quizaccess_spaced', 'preset', ['quizid' => $quizid]);
        return $name === false || isset(preset::all()[$name]) ? [] : ['spaced_preset' => preset::OWN];
    }

    #[\Override]
    public static function get_settings_sql($quizid) {
        return [
            // A quiz without a plan still gets values, else the settings form would start with empty fields.
            'COALESCE(spaced.enabled, 0) AS spaced_enabled,
             COALESCE(spaced.preset, :spacedpreset) AS spaced_preset,
             COALESCE(spaced.distances, :spaceddefault) AS spaced_distances,
             COALESCE(spaced.windowdays, 0) AS spaced_windowdays,
             COALESCE(spaced.startmode, :spacedstart) AS spaced_startmode,
             COALESCE(spaced.startdate, 0) AS spaced_startdate,
             COALESCE(spaced.startdate, 0) AS spaced_examdate,
             COALESCE(spaced.adapt, :spacedadapt) AS spaced_adapt,
             COALESCE(spaced.missed, :spacedmissed) AS spaced_missed,
             COALESCE(spaced.milestone, :spacedmilestone) AS spaced_milestone,
             COALESCE(spaced.reward, :spacedreward) AS spaced_reward,
             COALESCE(spaced.pauses, :spacedpauses) AS spaced_pauses,
             COALESCE(spaced.messages, 1) AS spaced_messages,
             COALESCE(spaced.calendar, 1) AS spaced_calendar,
             COALESCE(spaced.timechanged, 0) AS spaced_timechanged',
            'LEFT JOIN {quizaccess_spaced} spaced ON spaced.quizid = quiz.id',
            [
                'spacedpreset' => array_key_first(preset::all()),
                'spaceddefault' => schedule::DEFAULT,
                'spacedstart' => settings::START_ATTEMPT,
                'spacedadapt' => preset::defaults()['adapt'],
                'spacedmissed' => preset::defaults()['missed'],
                'spacedmilestone' => preset::defaults()['milestone'],
                'spacedreward' => preset::defaults()['reward'],
                'spacedpauses' => preset::defaults()['pauses'],
            ],
        ];
    }
}
