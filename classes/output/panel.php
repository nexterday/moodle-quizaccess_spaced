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
use quizaccess_spaced\local\verdict;

/**
 * What a person reads on the quiz page: the rhythm line and one sentence.
 *
 * The quiz page prints it inside of a paragraph, so the template uses spans only.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class panel implements renderable, templatable {
    /** @var int From this number of rounds on, the dots are small and have no dates. */
    private const MANY = 11;

    /**
     * Show a plan.
     *
     * @param plan $plan
     * @param int $now
     * @param \DateTimeZone $zone time zone of the person
     * @param \moodle_url|null $link page with all rounds, null when the line already stands on it
     */
    public function __construct(
        /** @var plan The plan. */
        private readonly plan $plan,
        /** @var int The moment to show. */
        private readonly int $now,
        /** @var \DateTimeZone Time zone of the person. */
        private readonly \DateTimeZone $zone,
        /** @var \moodle_url|null Page with all rounds. */
        private readonly ?\moodle_url $link = null,
    ) {
    }

    /**
     * The sentence under the line. It is also all that the app and other web services get.
     *
     * @return string plain text
     */
    public function sentence(): string {
        $verdict = $this->plan->verdict($this->now);
        $format = get_string('strftimedaydate', 'langconfig');
        $a = (object)[
            'round' => $verdict->round,
            'total' => $verdict->total,
            'opens' => userdate($verdict->opens, $format),
            // The last day on which it is open.
            'closes' => userdate($verdict->closes - 1, $format),
        ];
        $key = match (true) {
            !$this->plan->rounds => 'panelbegin',
            $verdict->state === verdict::DONE => 'paneldone',
            $verdict->state === verdict::PAUSED => 'panelpaused',
            $verdict->state === verdict::WAIT || $verdict->extra => 'panelwait',
            $verdict->closes > 0 => 'panelopenuntil',
            default => 'panelopen',
        };
        return get_string($key, 'quizaccess_spaced', $a);
    }

    /**
     * A second sentence, only when there is something a person has to know.
     *
     * @return string plain text, can be empty
     */
    private function more(): string {
        $next = $this->plan->next();
        if (!$next || $this->plan->is_paused()) {
            return '';
        }
        if ($this->plan->verdict($this->now)->extra) {
            return get_string('panelextra', 'quizaccess_spaced');
        }
        $over = array_values(array_filter($this->plan->rounds, fn($round) => $round->state !== engine::NEXT));
        $last = end($over);
        if ($last && in_array($last->state, [engine::MISSED, engine::FORGIVEN], true)) {
            $key = $last->state === engine::MISSED ? 'panelmissed' : 'panelforgiven';
            return get_string($key, 'quizaccess_spaced', $last->number);
        }
        if ($this->now < $next->opens && (int)$next->pace && (int)$next->pace !== 100) {
            return get_string($next->pace < 100 ? 'pacesooner' : 'pacelater', 'quizaccess_spaced');
        }
        if ($this->now >= $next->opens && !$next->attemptid && $this->plan->minutes) {
            return get_string('panelminutes', 'quizaccess_spaced', $this->plan->minutes);
        }
        return '';
    }

    /**
     * The dots of the line with their dates.
     *
     * @return array
     */
    private function steps(): array {
        $steps = [];
        foreach ($this->plan->rounds as $round) {
            $now = $round->state === engine::NEXT && $this->now >= $round->opens && !$this->plan->is_paused();
            $steps[] = [
                'number' => (int)$round->number,
                'state' => match (true) {
                    $now => 'now',
                    $round->state === engine::NEXT => 'ahead',
                    default => $round->state,
                },
                'time' => $now ? $this->now : ($round->timedone ?: (int)$round->opens),
            ];
        }
        foreach ($this->plan->forecast($this->zone, $this->now) as $number => $time) {
            $steps[] = ['number' => $number, 'state' => 'ahead', 'time' => $time];
        }
        return $steps;
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $steps = [];
        $before = null;
        foreach ($this->steps() as $step) {
            $date = $step['state'] === 'now'
                ? get_string('today', 'quizaccess_spaced')
                : userdate($step['time'], get_string('strftimedaymonth', 'quizaccess_spaced'));
            $days = $before === null ? 0 : max(0, $step['time'] - $before) / DAYSECS;
            $steps[] = [
                'state' => $step['state'],
                // Long distances grow slower than the days, else one year would push all others together.
                'grow' => number_format(log($days + 1, 2), 2, '.', ''),
                'date' => $date,
                'done' => $step['state'] === 'done',
                'forgiven' => $step['state'] === 'forgiven',
                'label' => get_string('step_' . $step['state'], 'quizaccess_spaced', (object)[
                    'round' => $step['number'],
                    'date' => $date,
                ]),
            ];
            $before = $step['time'];
        }
        return [
            'hasline' => count($steps) > 1,
            'many' => count($steps) >= self::MANY,
            'steps' => $steps,
            'label' => implode(' ', array_column($steps, 'label')),
            'sentence' => $this->sentence(),
            'more' => $this->more(),
            'link' => $this->plan->rounds && $this->link ? $this->link->out(false) : '',
        ];
    }
}
