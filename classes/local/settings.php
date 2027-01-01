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
    /** @var int Days between the last round and the exam. */
    public const EXAM_LEAD = 2;
    /** @var int Version of the stored form. */
    private const VERSION = 1;

    /**
     * Hold the rules. Use one of the named constructors, they check the values.
     *
     * @param int[] $distances days between the rounds
     * @param int $window days a round stays open, 0 until it is done
     * @param string $start one of the START constants
     * @param int $date day of round 1 or of the exam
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
    ) {
    }

    /**
     * Build the rules from loose values, for example of a form, a backup or the database.
     *
     * Everything is checked here, because a backup file can be edited by hand.
     *
     * @param array $values distances as text, window, start, date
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
        return new self($distances, $window, $start, $date);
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
        return new self($this->distances, $this->window, $keep ? $old->start : $this->start, $keep ? $old->date : $this->date);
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
     * Number of rounds: the first one and one after each distance.
     *
     * @return int
     */
    public function total(): int {
        return count($this->distances) + 1;
    }

    /**
     * Attempts a person needs for the whole plan.
     *
     * @return int
     */
    public function attempts_needed(): int {
        return $this->total();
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
