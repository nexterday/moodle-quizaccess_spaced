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
 * What a run of rounds in time earns: one missed round is forgiven, or an extra practice attempt.
 *
 * Derived from the rounds each time and never counted in a field, so it cannot run apart from them.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rhythm {
    /**
     * Keep the result.
     *
     * @param int $intime rounds done in time
     * @param int $togo rounds in time until the next milestone, 0 without milestones
     * @param int $forgive how many more missed rounds are forgiven
     * @param int $extras extra practice attempts earned so far, used ones included
     */
    private function __construct(
        /** @var int Rounds done in time. */
        public readonly int $intime,
        /** @var int Rounds in time until the next milestone. */
        public readonly int $togo,
        /** @var int How many more missed rounds are forgiven. */
        public readonly int $forgive,
        /** @var int Extra practice attempts earned so far. */
        public readonly int $extras,
    ) {
    }

    /**
     * Go through the rounds and decide which missed ones are forgiven.
     *
     * @param \stdClass[] $rounds their state changes between missed and forgiven
     * @param settings $settings
     * @return self
     */
    public static function of(array $rounds, settings $settings): self {
        $step = $settings->milestone;
        $intime = $progress = $best = $forgive = $extras = 0;
        $missed = null;
        foreach ($rounds as $round) {
            if ($round->state === engine::DONE) {
                $intime++;
                $progress++;
                // A milestone counts once, also when a missed round led below it and the next one back to it.
                if ($step && $progress > $best && $progress % $step === 0) {
                    $forgive += (int)$settings->rewards_forgiveness();
                    $extras += (int)$settings->rewards_extra();
                }
                $best = max($best, $progress);
            } else if ($round->state === engine::MISSED || $round->state === engine::FORGIVEN) {
                $round->state = engine::MISSED;
                if (!$forgive && $settings->missed === settings::MISSED_COUNTS) {
                    $progress = max(0, $progress - 1);
                }
                $missed = $round;
            }
            if ($missed && $forgive) {
                $missed->state = engine::FORGIVEN;
                $missed = null;
                $forgive--;
            }
        }
        return new self($intime, $step ? $step - $progress % $step : 0, $forgive, $extras);
    }
}
