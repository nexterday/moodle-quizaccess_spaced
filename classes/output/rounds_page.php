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

namespace quizaccess_spaced\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use quizaccess_spaced\local\engine;
use quizaccess_spaced\local\plan;

/**
 * All rounds of one person in one quiz: the line, what it has earned, a list and the pause.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rounds_page implements renderable, templatable {
    /**
     * Show the plan of the current person.
     *
     * @param plan $plan
     * @param int $now
     * @param \DateTimeZone $zone
     * @param int $cmid
     * @param float[] $results number of the round => result that the person may see
     */
    public function __construct(
        /** @var plan The plan. */
        private readonly plan $plan,
        /** @var int The moment to show. */
        private readonly int $now,
        /** @var \DateTimeZone Time zone of the person. */
        private readonly \DateTimeZone $zone,
        /** @var int Course module of the quiz. */
        private readonly int $cmid,
        /** @var float[] Results that the person may see. */
        private readonly array $results = [],
    ) {
    }

    /**
     * What the rounds in time have earned, in sentences.
     *
     * @return string[]
     */
    private function earned(): array {
        $settings = $this->plan->settings;
        if (!$settings->milestone || !$this->plan->rounds) {
            return [];
        }
        $rhythm = $this->plan->rhythm();
        $text = fn(string $key, $a = null) => get_string($key, 'quizaccess_spaced', $a);
        $lines = [$text('intime', $rhythm->intime)];
        if ($rhythm->forgive) {
            $lines[] = $text('forgiveleft', $rhythm->forgive);
        }
        if ($this->plan->extras_left() && $this->plan->next()) {
            $lines[] = $text('extraleft', $this->plan->extras_left());
        }
        if ($this->plan->next()) {
            $lines[] = $text('togo_' . $settings->reward, $rhythm->togo);
        }
        return $lines;
    }

    /**
     * One row per round, with the expected dates of those that are still ahead.
     *
     * @return array
     */
    private function rows(): array {
        $format = get_string('strftimedaydate', 'langconfig');
        $rows = [];
        foreach ($this->plan->rounds as $round) {
            $open = $round->state === engine::NEXT && $this->now >= $round->opens && !$this->plan->is_paused();
            $state = $round->state === engine::NEXT ? ($open ? 'now' : 'ahead') : $round->state;
            $pace = $round->state === engine::NEXT ? (int)$round->pace : 100;
            $percent = isset($this->results[$round->number]) ? (int)round($this->results[$round->number] * 100) : null;
            $rows[] = [
                'number' => (int)$round->number,
                'hasresult' => $percent !== null,
                'percent' => $percent,
                'date' => $round->state === engine::SKIPPED ? '' : userdate($round->timedone ?: $round->opens, $format),
                'state' => get_string('state_' . $state, 'quizaccess_spaced'),
                'until' => $open && $round->closes
                    ? get_string('openuntil', 'quizaccess_spaced', userdate($round->closes - 1, $format)) : '',
                'why' => $pace > 0 && $pace !== 100
                    ? get_string($pace < 100 ? 'pacesooner' : 'pacelater', 'quizaccess_spaced') : '',
            ];
        }
        foreach ($this->plan->is_paused() ? [] : $this->plan->forecast($this->zone, $this->now) as $number => $time) {
            $rows[] = [
                'number' => $number,
                'hasresult' => false,
                'date' => $this->plan->settings->is_fixed()
                    ? userdate($time, $format) : get_string('about', 'quizaccess_spaced', userdate($time, $format)),
                'state' => get_string('state_ahead', 'quizaccess_spaced'),
                'until' => '',
                'why' => '',
            ];
        }
        return $rows;
    }

    /**
     * The card with the button to pause or to go on.
     *
     * @return array|null null when there is nothing to offer
     */
    private function pause(): ?array {
        $next = $this->plan->next();
        $left = $this->plan->pauses_left();
        if ($this->plan->is_paused()) {
            $since = userdate($this->plan->row->pausedsince, get_string('strftimedaydate', 'langconfig'));
            $text = get_string('pausedsince', 'quizaccess_spaced', $since);
            $action = 'resume';
        } else if ($next && !$next->attemptid && $this->plan->settings->pauses) {
            $kind = $this->plan->settings->is_fixed() ? 'pausefixed' : 'pausepersonal';
            $text = $left ? get_string($kind, 'quizaccess_spaced', $left) : get_string('nopauseleft', 'quizaccess_spaced');
            $action = $left ? 'pause' : '';
        } else {
            return null;
        }
        return [
            'text' => $text,
            'action' => $action,
            'button' => $action ? get_string($action, 'quizaccess_spaced') : '',
            'url' => (new \moodle_url('/mod/quiz/accessrule/spaced/rounds.php'))->out(false),
            'cmid' => $this->cmid,
            'sesskey' => sesskey(),
        ];
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $earned = $this->earned();
        return [
            'panel' => (new panel($this->plan, $this->now, $this->zone))->export_for_template($output),
            'quizurl' => (new \moodle_url('/mod/quiz/view.php', ['id' => $this->cmid]))->out(false),
            'overviewurl' => (new \moodle_url('/mod/quiz/accessrule/spaced/overview.php'))->out(false),
            'hasearned' => (bool)$earned,
            'earned' => $earned,
            'hasrows' => (bool)$this->plan->rounds,
            'rows' => $this->rows(),
            'pause' => $this->pause(),
        ];
    }
}
