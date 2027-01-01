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

use mod_quiz\quiz_attempt;

/**
 * Works out the rounds of a plan from the attempts.
 *
 * Pure calculation: rows in, rows out, no database. It can be repeated at any time and gives the same rounds
 * again, so nothing has to listen while an attempt is started or handed in, and a lost run is made up by the next one.
 *
 * A round is an object with number, opens, closes, attemptid, state, timedone and pace. At most one is in the state
 * next: it has a date, is open or is being worked on. Rounds after it are not stored, they depend on it.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class engine {
    /** @var string The next round: dated, open or running. */
    public const NEXT = 'next';
    /** @var string Done in time. */
    public const DONE = 'done';
    /** @var string Closed without an attempt. */
    public const MISSED = 'missed';
    /** @var string Missed, and a run of rounds in time made up for it. */
    public const FORGIVEN = 'forgiven';
    /** @var string Not meant for this person, for example before a late enrolment. */
    public const SKIPPED = 'skipped';

    /**
     * Set up the calculation for one person.
     *
     * @param settings $settings rules of this plan
     * @param results $results
     * @param \DateTimeZone $zone time zone of the person
     * @param int $since when the rule was switched on, earlier attempts only count as a beginning
     * @param \Closure|null $adjust gets number of the round, result of the one before and days; returns the days to take
     */
    public function __construct(
        /** @var settings Rules of this plan. */
        private readonly settings $settings,
        /** @var results What the person may know. */
        private readonly results $results,
        /** @var \DateTimeZone Time zone of the person. */
        private readonly \DateTimeZone $zone,
        /** @var int When the rule was switched on. */
        private readonly int $since = 0,
        /** @var \Closure|null Another say in the distance. */
        private readonly ?\Closure $adjust = null,
    ) {
    }

    /**
     * Bring the rounds up to date.
     *
     * @param \stdClass[] $rounds stored rounds in their order
     * @param \stdClass[] $attempts rows of quiz_attempts by id, in their order, without previews and prepared ones
     * @param int $now
     * @return \stdClass[] the rounds as they are now, new ones without an id
     */
    public function advance(array $rounds, array $attempts, int $now): array {
        $rounds = $this->take_back_deleted(array_map(fn($round) => clone($round), array_values($rounds)), $attempts, $now);
        if (!$rounds) {
            $rounds = $this->begin($attempts, $now);
        } else if (($last = end($rounds))->state !== self::NEXT && $last->number < $this->settings->total()) {
            $rounds = $this->go_on($rounds, $attempts, $now);
        } else {
            $rounds = $this->decide_pace($rounds, $attempts, $now);
        }
        // Each turn ends one round, so this stops after the last one at the latest.
        while ($rounds && ($round = end($rounds))->state === self::NEXT) {
            $this->link($round, $rounds, $attempts);
            $attempt = $round->attemptid ? $attempts[$round->attemptid] : null;
            if ($attempt && in_array($attempt->state, [quiz_attempt::FINISHED, quiz_attempt::SUBMITTED], true)) {
                $round->state = self::DONE;
                $round->timedone = (int)$attempt->timefinish;
                $from = $round->timedone;
            } else if (!$attempt && $round->closes && $now >= $round->closes) {
                $round->state = self::MISSED;
                // The last day on which it was open, and not the midnight after it.
                $from = $round->closes - 1;
            } else {
                break;
            }
            // Before the next date is worked out: a forgiven round does not bring the next one closer.
            rhythm::of($rounds, $this->settings);
            if ($round->number >= $this->settings->total()) {
                break;
            }
            $rounds[] = $this->following($round, $from, $attempt);
        }
        return $rounds;
    }

    /**
     * A new round.
     *
     * @param int $number
     * @param int $opens
     * @param int $closes
     * @param string $state
     * @return \stdClass
     */
    private static function round(int $number, int $opens, int $closes, string $state = self::NEXT): \stdClass {
        return (object)[
            'number' => $number,
            'opens' => $opens,
            'closes' => $closes,
            'attemptid' => null,
            'state' => $state,
            'timedone' => 0,
            'pace' => 100,
        ];
    }

    /**
     * The first rounds of a person without any.
     *
     * @param \stdClass[] $attempts
     * @param int $now
     * @return \stdClass[] empty as long as the person has not begun
     */
    private function begin(array $attempts, int $now): array {
        if ($this->settings->is_fixed()) {
            return $this->fixed_from(1, $attempts, $now);
        }
        $pass = $this->settings->start === settings::START_PASS;
        $first = null;
        foreach ($attempts as $attempt) {
            if ($attempt->state === quiz_attempt::ABANDONED || ($pass && !$this->results->passes($attempt))) {
                continue;
            }
            $first = $attempt;
            // Of the attempts from before the rule was switched on, the last one counts as round 1.
            if (!$attempt->timefinish || $attempt->timefinish >= $this->since) {
                break;
            }
        }
        if (!$first) {
            return [];
        }
        $round = self::round(1, (int)$first->timestart, 0);
        $round->attemptid = (int)$first->id;
        // The days count from the moment the person could know about the plan: when the rule came, or when a result
        // that was hidden became visible. Else round 2 could have been missed before anybody heard of it.
        $known = $pass && $now - $first->timefinish > DAYSECS ? $now : $this->since;
        if ($first->timefinish && $first->timefinish < $known) {
            $round->state = self::DONE;
            $round->timedone = $known;
            return $this->settings->total() > 1 ? [$round, $this->following($round, $known, $first)] : [$round];
        }
        return [$round];
    }

    /**
     * Rounds of a plan with the same days for everybody, from a number up to the first one that is not over.
     *
     * Rounds that were over before this person came are not missed: nobody could have asked for them.
     *
     * @param int $number
     * @param \stdClass[] $attempts
     * @param int $now
     * @return \stdClass[]
     */
    private function fixed_from(int $number, array $attempts, int $now): array {
        $rounds = [];
        for (; $number <= $this->settings->total(); $number++) {
            $round = self::round($number, $this->settings->fixed_opening($number), $this->settings->fixed_closing($number));
            $rounds[] = $round;
            $inside = array_filter(
                $attempts,
                fn($attempt) => $attempt->timestart >= $round->opens && $attempt->timestart < $round->closes,
            );
            if (!$round->closes || $now < $round->closes || $inside) {
                break;
            }
            $round->state = self::SKIPPED;
        }
        return $rounds;
    }

    /**
     * Give a date again to the next round, after its old date was thrown away: the settings have changed,
     * the plan got longer, or the rule was off for a while.
     *
     * @param \stdClass[] $rounds the last one is over
     * @param \stdClass[] $attempts
     * @param int $now
     * @return \stdClass[]
     */
    private function go_on(array $rounds, array $attempts, int $now): array {
        $last = end($rounds);
        if ($this->settings->is_fixed()) {
            return array_merge($rounds, $this->fixed_from($last->number + 1, $attempts, $now));
        }
        $from = max($last->timedone ?: $last->closes - 1, $this->since);
        $round = $this->following($last, $from, $attempts[$last->attemptid ?? 0] ?? null);
        if ($round->closes && $now >= $round->closes) {
            // Nobody misses a round through a change of the teacher.
            $round->closes = schedule::day_after($now, max(1, $this->settings->window), $this->zone);
        }
        return array_merge($rounds, [$round]);
    }

    /**
     * The round after another one.
     *
     * @param \stdClass $round the round that is over
     * @param int $from moment from which the days count
     * @param \stdClass|null $attempt the work in the round that is over
     * @return \stdClass
     */
    private function following(\stdClass $round, int $from, ?\stdClass $attempt): \stdClass {
        $number = $round->number + 1;
        if ($this->settings->is_fixed()) {
            return self::round($number, $this->settings->fixed_opening($number), $this->settings->fixed_closing($number));
        }
        $fraction = $attempt ? $this->results->fraction($attempt) : null;
        $pace = $this->settings->pace($fraction);
        if ($round->state === self::MISSED && $this->settings->missed === settings::MISSED_SOONER) {
            $pace = 50;
        }
        $planned = $this->settings->distances[$round->number - 1];
        $days = max(1, (int)round($planned * $pace / 100));
        $pace = $days === $planned ? 100 : $pace;
        $days = $this->adjust ? ($this->adjust)($number, $fraction, $days) : $days;
        $opens = schedule::day_after($from, $days, $this->zone);
        $window = $this->settings->window;
        $next = self::round($number, $opens, $window ? schedule::day_after($opens, $window, $this->zone) : 0);
        // 0 stands for not decided: the result comes later, from a teacher or from the queue of the quiz.
        $next->pace = $attempt && $this->settings->adapt !== 'off' && $this->results->is_waiting($attempt) ? 0 : $pace;
        return $next;
    }

    /**
     * The round before was graded after the next date was worked out: work it out again, unless that day has come.
     *
     * @param \stdClass[] $rounds
     * @param \stdClass[] $attempts
     * @param int $now
     * @return \stdClass[]
     */
    private function decide_pace(array $rounds, array $attempts, int $now): array {
        $next = end($rounds);
        $before = prev($rounds);
        $attempt = $before ? $attempts[$before->attemptid ?? 0] ?? null : null;
        if ($next->state !== self::NEXT || (int)$next->pace !== 0 || !$attempt || $this->results->is_waiting($attempt)) {
            return $rounds;
        }
        if ($now >= $next->opens) {
            $next->pace = 100;
            return $rounds;
        }
        $new = $this->following($before, (int)$before->timedone, $attempt);
        foreach (['opens', 'closes', 'pace'] as $field) {
            $next->$field = $new->$field;
        }
        // Graded after the earlier day has passed: the round still gets its full time.
        if ($next->opens < $now) {
            $next->opens = schedule::day_after($now, 1, $this->zone);
            $next->closes = $next->closes ? schedule::day_after($next->opens, $this->settings->window, $this->zone) : 0;
        }
        return $rounds;
    }

    /**
     * Go on after a pause. In a personal plan all dates move by the days of the pause, and a
     * pause that ends on the same day moves nothing. The days of a class do not
     * move, so rounds that closed in the meantime are left out.
     *
     * @param \stdClass[] $rounds stored rounds in their order
     * @param \stdClass[] $attempts
     * @param int $since when the pause began
     * @param int $now
     * @return \stdClass[]
     */
    public function resume(array $rounds, array $attempts, int $since, int $now): array {
        $rounds = array_map(fn($round) => clone($round), array_values($rounds));
        $next = end($rounds);
        if (!$next || $next->state !== self::NEXT || $next->attemptid) {
            return $rounds;
        }
        if ($this->settings->is_fixed()) {
            array_pop($rounds);
            return array_merge($rounds, $this->fixed_from((int)$next->number, $attempts, $now));
        }
        $days = schedule::days_between($since, $now, $this->zone);
        if ($next->opens > $since) {
            $next->opens = schedule::shift((int)$next->opens, $days, $this->zone);
        }
        if ($next->closes) {
            $next->closes = schedule::shift((int)$next->closes, $days, $this->zone);
        }
        return $rounds;
    }

    /**
     * Find the attempt that belongs to the next round.
     *
     * @param \stdClass $round changed in place
     * @param \stdClass[] $rounds
     * @param \stdClass[] $attempts
     */
    private function link(\stdClass $round, array $rounds, array $attempts): void {
        $gone = fn($id) => !isset($attempts[$id]) || $attempts[$id]->state === quiz_attempt::ABANDONED;
        if ($round->attemptid && $gone($round->attemptid)) {
            // Work that was never handed in does not end a round. It can be tried again while it is open.
            $round->attemptid = null;
        }
        if ($round->attemptid) {
            return;
        }
        $used = array_column($rounds, 'attemptid', 'attemptid');
        foreach ($attempts as $id => $attempt) {
            if (!isset($used[$id]) && !$gone($id) && $attempt->timestart >= $round->opens) {
                $round->attemptid = (int)$id;
                return;
            }
        }
    }

    /**
     * A teacher who deletes the last attempt of a person wants that round to be done again.
     *
     * Older rounds stay done: the plan has gone on since, and their dates cannot come back.
     *
     * @param \stdClass[] $rounds
     * @param \stdClass[] $attempts
     * @param int $now
     * @return \stdClass[]
     */
    private function take_back_deleted(array $rounds, array $attempts, int $now): array {
        $stored = $rounds;
        $done = array_filter($rounds, fn($round) => $round->state === self::DONE);
        if (!$done || !array_filter($rounds, fn($round) => isset($attempts[$round->attemptid ?? 0]))) {
            // All work of this person is gone: start again from the beginning. Without any work there is nothing to take back.
            return $done ? [] : $rounds;
        }
        if (end($rounds)->state === self::NEXT && !end($rounds)->attemptid) {
            array_pop($rounds);
        }
        $last = end($rounds);
        if ($last->state !== self::DONE || isset($attempts[$last->attemptid ?? 0])) {
            return $stored;
        }
        $last->state = self::NEXT;
        $last->attemptid = null;
        $last->timedone = 0;
        if ($last->closes && !$this->settings->is_fixed()) {
            $last->closes = max($last->closes, schedule::day_after($now, max(1, $this->settings->window), $this->zone));
        }
        return $rounds;
    }
}
