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
 * The plan of one person in one quiz, as it is at this moment. Only for reading.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plan {
    /** @var string Rounds are coming or open. */
    public const ACTIVE = 'active';
    /** @var string Stopped by the person for a while. */
    public const PAUSED = 'paused';
    /** @var string All rounds are over. */
    public const DONE = 'done';

    /**
     * Hold a plan.
     *
     * @param settings $settings rules that hold for this person
     * @param \stdClass[] $rounds rounds in their order, empty before the first attempt
     * @param \stdClass|null $row stored plan, null before the first attempt
     * @param int $extrasused attempts made between two rounds
     * @param int $minutes how long the last round took, 0 when that says nothing
     */
    public function __construct(
        /** @var settings Rules that hold for this person. */
        public readonly settings $settings,
        /** @var \stdClass[] Rounds in their order. */
        public readonly array $rounds,
        /** @var \stdClass|null Stored plan. */
        public readonly ?\stdClass $row = null,
        /** @var int Attempts made between two rounds. */
        public readonly int $extrasused = 0,
        /** @var int How long the last round took. */
        public readonly int $minutes = 0,
    ) {
    }

    /**
     * Whether the person has paused.
     *
     * @return bool
     */
    public function is_paused(): bool {
        return $this->row && $this->row->state === self::PAUSED;
    }

    /**
     * How often the person may still pause.
     *
     * @return int
     */
    public function pauses_left(): int {
        return max(0, $this->settings->pauses - (int)($this->row->pausesused ?? 0));
    }

    /**
     * What the rounds so far have earned.
     *
     * @return rhythm
     */
    public function rhythm(): rhythm {
        return rhythm::of(array_map(fn($round) => clone($round), $this->rounds), $this->settings);
    }

    /**
     * Extra practice attempts that are earned and not used.
     *
     * @return int
     */
    public function extras_left(): int {
        return max(0, $this->rhythm()->extras - $this->extrasused);
    }

    /**
     * The round that is dated, open or running.
     *
     * @return \stdClass|null
     */
    public function next(): ?\stdClass {
        $last = $this->rounds ? $this->rounds[array_key_last($this->rounds)] : null;
        return $last && $last->state === engine::NEXT ? $last : null;
    }

    /**
     * Whether a person can start now.
     *
     * @param int $now
     * @return verdict
     */
    public function verdict(int $now): verdict {
        $total = $this->settings->total();
        if (!$this->rounds) {
            return new verdict(verdict::OPEN, 1, $total);
        }
        if (!$next = $this->next()) {
            return new verdict(verdict::DONE, $total, $total);
        }
        $extra = false;
        if ($this->is_paused()) {
            $state = verdict::PAUSED;
        } else if ($now >= $next->opens) {
            $state = verdict::OPEN;
        } else {
            $extra = $this->extras_left() > 0;
            $state = $extra ? verdict::OPEN : verdict::WAIT;
        }
        return new verdict($state, (int)$next->number, $total, (int)$next->opens, (int)$next->closes, $extra);
    }

    /**
     * Opening dates of the rounds that are not stored yet, if everything goes as planned.
     *
     * @param \DateTimeZone $zone time zone of the person
     * @param int $now a personal round that is open counts as done now at the earliest
     * @return int[] number of the round => date, empty before the first attempt
     */
    public function forecast(\DateTimeZone $zone, int $now): array {
        $dates = [];
        if ($next = $this->next()) {
            $opens = max((int)$next->opens, $now);
            for ($number = $next->number + 1; $number <= $this->settings->total(); $number++) {
                $opens = $this->settings->is_fixed()
                    ? $this->settings->fixed_opening($number)
                    : schedule::day_after($opens, $this->settings->distances[$number - 2], $zone);
                $dates[$number] = $opens;
            }
        }
        return $dates;
    }
}
