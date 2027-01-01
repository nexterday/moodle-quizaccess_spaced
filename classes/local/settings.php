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

namespace quizaccess_spaced\local;

/**
 * The rules of a plan: what a teacher has chosen for a quiz.
 *
 * A plan keeps a copy of the rules that held when the person began. A later change in the quiz therefore
 * does not move the dates of people who are in the middle.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings {
    /** @var string Each person begins with the first attempt. */
    public const START_ATTEMPT = 'attempt';
    /** @var string Each person begins with the first attempt that passes. */
    public const START_PASS = 'pass';
    /** @var string The same days for everybody, counted from a date. */
    public const START_DATE = 'date';
    /** @var string The same days for everybody, counted back from an exam. */
    public const START_EXAM = 'exam';
    /** @var string[] How much a result moves the next round. */
    public const ADAPT = ['off', 'gentle', 'strong'];
    /** @var string A missed round changes nothing else. */
    public const MISSED_GOES_ON = 'go';
    /** @var string After a missed round the next one comes in half the time. */
    public const MISSED_SOONER = 'sooner';
    /** @var string A missed round takes one off on the way to the next milestone. */
    public const MISSED_COUNTS = 'counts';
    /** @var string[] What a milestone earns. */
    public const REWARD = ['forgive', 'extra', 'both'];
    /** @var int Days between the last round and the exam. */
    public const EXAM_LEAD = 2;
    /** @var int Pauses a teacher can allow at most. */
    public const MAX_PAUSES = 20;
    /** @var int Version of the stored form. */
    private const VERSION = 1;

    /**
     * Hold the rules. Use one of the named constructors, they check the values.
     *
     * @param int[] $distances days between the rounds
     * @param int $window days a round stays open, 0 until it is done
     * @param string $start one of the START constants
     * @param int $date day of round 1 or of the exam
     * @param string $adapt one of ADAPT
     * @param string $missed one of the MISSED constants
     * @param int $milestone rounds in time for a reward, 0 for none
     * @param string $reward one of REWARD
     * @param int $pauses how often a person may pause
     */
    private function __construct(
        /** @var int[] Days between the rounds. */
        public readonly array $distances,
        /** @var int Days a round stays open, 0 until it is done. */
        public readonly int $window,
        /** @var string One of the START constants. */
        public readonly string $start,
        /** @var int Day of round 1 or of the exam. */
        public readonly int $date,
        /** @var string How much a result moves the next round. */
        public readonly string $adapt,
        /** @var string What a missed round means. */
        public readonly string $missed,
        /** @var int Rounds in time for a reward, 0 for none. */
        public readonly int $milestone,
        /** @var string What a milestone earns. */
        public readonly string $reward,
        /** @var int How often a person may pause. */
        public readonly int $pauses,
    ) {
    }

    /**
     * Build the rules from loose values, for example of a form, a backup or the database.
     *
     * Everything is checked here, because a backup file can be edited by hand.
     *
     * @param array $values distances as text, window, start, date, adapt, missed, milestone, reward, pauses
     * @return self|null null without readable distances or without a needed date
     */
    public static function from_values(array $values): ?self {
        $distances = schedule::parse((string)($values['distances'] ?? ''));
        $start = (string)($values['start'] ?? self::START_ATTEMPT);
        if (!in_array($start, self::starts(), true)) {
            $start = self::START_ATTEMPT;
        }
        $fixed = in_array($start, [self::START_DATE, self::START_EXAM], true);
        $date = $fixed ? max(0, (int)($values['date'] ?? 0)) : 0;
        if ($distances === null || ($fixed && !$date)) {
            return null;
        }
        $window = min(schedule::MAX_DAYS, max(0, (int)($values['window'] ?? 0)));
        $one = fn(string $key, array $allowed) => in_array($values[$key] ?? '', $allowed, true) ? $values[$key] : $allowed[0];
        return new self(
            $distances,
            $window,
            $start,
            $date,
            $one('adapt', self::ADAPT),
            $one('missed', self::missed_options()),
            min(schedule::MAX_DISTANCES, max(0, (int)($values['milestone'] ?? 0))),
            $one('reward', self::REWARD),
            min(self::MAX_PAUSES, max(0, (int)($values['pauses'] ?? 0))),
        );
    }

    /**
     * The rules of a quiz, from the fields that the rule adds to the quiz record.
     *
     * @param \stdClass $quiz
     * @return self|null null when the quiz is not spaced
     */
    public static function from_quiz(\stdClass $quiz): ?self {
        return empty($quiz->spaced_enabled) ? null : self::from_values([
            'distances' => $quiz->spaced_distances,
            'window' => $quiz->spaced_windowdays,
            'start' => $quiz->spaced_startmode,
            'date' => $quiz->spaced_startdate,
            'adapt' => $quiz->spaced_adapt,
            'missed' => $quiz->spaced_missed,
            'milestone' => $quiz->spaced_milestone,
            'reward' => $quiz->spaced_reward,
            'pauses' => $quiz->spaced_pauses,
        ]);
    }

    /**
     * Read the copy that a plan keeps.
     *
     * @param string $json
     * @return self|null null when it cannot be read
     */
    public static function from_json(string $json): ?self {
        $values = json_decode($json, true);
        return is_array($values) ? self::from_values(array_filter($values, 'is_scalar')) : null;
    }

    /**
     * These rules for somebody who has begun with older ones. The way to begin stays: a personal plan does not
     * turn into class dates in the middle.
     *
     * @param self $old
     * @return self
     */
    public function for_begun(self $old): self {
        $keep = !($this->is_fixed() && $old->is_fixed());
        $values = json_decode($this->to_json(), true);
        return self::from_values($keep ? ['start' => $old->start, 'date' => $old->date] + $values : $values);
    }

    /**
     * The copy for a plan.
     *
     * @return string
     */
    public function to_json(): string {
        return json_encode([
            'v' => self::VERSION,
            'distances' => implode(',', $this->distances),
            'window' => $this->window,
            'start' => $this->start,
            'date' => $this->date,
            'adapt' => $this->adapt,
            'missed' => $this->missed,
            'milestone' => $this->milestone,
            'reward' => $this->reward,
            'pauses' => $this->pauses,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * All ways to begin.
     *
     * @return string[]
     */
    public static function starts(): array {
        return [self::START_ATTEMPT, self::START_PASS, self::START_DATE, self::START_EXAM];
    }

    /**
     * All meanings of a missed round.
     *
     * @return string[]
     */
    public static function missed_options(): array {
        return [self::MISSED_GOES_ON, self::MISSED_SOONER, self::MISSED_COUNTS];
    }

    /**
     * Whether a milestone forgives a missed round.
     *
     * @return bool
     */
    public function rewards_forgiveness(): bool {
        return $this->milestone > 0 && $this->reward !== 'extra';
    }

    /**
     * Whether a milestone earns an extra practice attempt.
     *
     * @return bool
     */
    public function rewards_extra(): bool {
        return $this->milestone > 0 && $this->reward !== 'forgive';
    }

    /**
     * How the result of a round changes the way to the next one.
     *
     * @param float|null $fraction from 0 to 1, null when the person may not know it
     * @return int percent of the planned days
     */
    public function pace(?float $fraction): int {
        if ($fraction === null || $this->adapt === 'off' || $this->is_fixed()) {
            return 100;
        }
        $change = $this->adapt === 'strong' ? 50 : 25;
        return 100 + ($fraction >= 0.8 ? $change : ($fraction < 0.5 ? -$change : 0));
    }

    /**
     * Number of rounds: the first one and one after each distance.
     *
     * @return int
     */
    public function total(): int {
        return count($this->distances) + 1;
    }

    /**
     * Attempts a person needs for the whole plan, with every extra attempt that can be earned before the last round.
     *
     * @return int
     */
    public function attempts_needed(): int {
        return $this->total() + ($this->rewards_extra() ? intdiv($this->total() - 1, $this->milestone) : 0);
    }

    /**
     * Whether everybody has the same days.
     *
     * @return bool
     */
    public function is_fixed(): bool {
        return $this->start === self::START_DATE || $this->start === self::START_EXAM;
    }

    /**
     * When a round opens in a plan with the same days for everybody.
     *
     * The time zone of the server is used, so that it is the same moment for the whole class.
     *
     * @param int $number from 1
     * @return int
     */
    public function fixed_opening(int $number): int {
        $days = array_sum(array_slice($this->distances, 0, $number - 1));
        if ($this->start === self::START_EXAM) {
            $days -= array_sum($this->distances) + self::EXAM_LEAD;
        }
        return schedule::shift($this->date, $days, \core_date::get_server_timezone_object());
    }

    /**
     * When a round closes in a plan with the same days for everybody. Never later than the next one opens.
     *
     * @param int $number from 1
     * @return int 0 when it stays open
     */
    public function fixed_closing(int $number): int {
        $limits = [];
        if ($this->window) {
            $limits[] = schedule::shift($this->fixed_opening($number), $this->window, \core_date::get_server_timezone_object());
        }
        if ($number < $this->total()) {
            $limits[] = $this->fixed_opening($number + 1);
        } else if ($this->start === self::START_EXAM) {
            $limits[] = $this->date;
        }
        return $limits ? min($limits) : 0;
    }
}
