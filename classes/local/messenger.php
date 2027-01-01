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

use mod_quiz\quiz_settings;

/**
 * Tells people that a round is open, and once more shortly before it closes.
 *
 * One message for all quizzes that are due at the same time. Never at night, never twice, and nothing to somebody who
 * cannot open the quiz.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class messenger {
    /** @var int First hour of the day for messages, in the time zone of the person. */
    private const MORNING = 7;
    /** @var int No messages from this hour on. */
    private const EVENING = 21;
    /** @var int Seconds before the end in which the second message may go out. */
    private const SOON = DAYSECS;
    /** @var \stdClass[] Quizzes of this run by id. */
    private array $quizzes = [];
    /** @var int Messages accepted in this run. */
    private int $sent = 0;

    /**
     * Prepare a run.
     *
     * @param int $now
     * @param int $seconds how long it may take
     */
    public function __construct(
        /** @var int The moment of this run. */
        private readonly int $now,
        /** @var int How long it may take. */
        private readonly int $seconds = 240,
    ) {
    }

    /**
     * Send everything that is due.
     *
     * @return int number of messages
     */
    public function run(): int {
        global $DB;
        // The opening is told once. The end only if the person heard of the opening some time before.
        $sql = "SELECT r.id, r.number, r.opens, r.closes, r.toldopen, p.userid, p.quizid
                  FROM {quizaccess_spaced_round} r
                  JOIN {quizaccess_spaced_plan} p ON p.id = r.planid AND p.state = :active
                  JOIN {quizaccess_spaced} s ON s.quizid = p.quizid AND s.enabled = 1 AND s.messages = 1
                  JOIN {user} u ON u.id = p.userid AND u.deleted = 0 AND u.suspended = 0
                 WHERE " . exemption::sql_not_exempt('p.quizid', 'p.userid') . " AND r.state = :next AND r.attemptid IS NULL
                       AND r.opens <= :now1
                       AND (r.closes = 0 OR r.closes > :now2)
                       AND (r.toldopen = 0
                            OR (r.toldclose = 0 AND r.closes > 0 AND r.closes <= :soon AND r.toldopen <= :before))
              ORDER BY p.userid, r.opens, r.id";
        $rows = $DB->get_recordset_sql($sql, [
            'active' => plan::ACTIVE,
            'next' => engine::NEXT,
            'now1' => $this->now,
            'now2' => $this->now,
            'soon' => $this->now + self::SOON,
            'before' => $this->now - 12 * HOURSECS,
        ]);
        $end = \core\di::get(\core\clock::class)->time() + $this->seconds;
        $user = 0;
        $due = [];
        foreach ($rows as $row) {
            if ($due && (int)$row->userid !== $user) {
                $this->tell($user, $due);
                $due = [];
                if (\core\di::get(\core\clock::class)->time() > $end) {
                    break;
                }
            }
            $user = (int)$row->userid;
            $due[] = $row;
        }
        $rows->close();
        if ($due) {
            $this->tell($user, $due);
        }
        return $this->sent;
    }

    /**
     * Tell one person about the rounds that are due. A fault with one person does not hold up the others.
     *
     * @param int $userid
     * @param \stdClass[] $rounds
     */
    private function tell(int $userid, array $rounds): void {
        global $DB;
        try {
            $user = \core_user::get_user($userid, '*', MUST_EXIST);
            $hour = (int)(new \DateTimeImmutable("@$this->now"))
                ->setTimezone(new \DateTimeZone(\core_date::get_user_timezone($user)))->format('G');
            if ($hour < self::MORNING || $hour >= self::EVENING) {
                return;
            }
            $rounds = array_filter($rounds, fn($round) => $this->can_start($round, $user));
            if ($rounds && message_send($this->message($user, array_values($rounds)))) {
                $this->sent++;
                foreach ($rounds as $round) {
                    $field = $round->toldopen ? 'toldclose' : 'toldopen';
                    $DB->set_field('quizaccess_spaced_round', $field, $this->now, ['id' => $round->id]);
                }
            }
        } catch (\Throwable $e) {
            mtrace("Message to user $userid: " . $e->getMessage());
        }
    }

    /**
     * Whether the person can open the quiz and start the round now.
     *
     * @param \stdClass $round
     * @param \stdClass $user
     * @return bool
     */
    private function can_start(\stdClass $round, \stdClass $user): bool {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/lib.php');
        $quizid = (int)$round->quizid;
        $this->quizzes[$quizid] ??= quiz_settings::create($quizid)->get_quiz();
        $quiz = quiz_update_effective_access(clone($this->quizzes[$quizid]), $user->id);
        $cm = get_fast_modinfo($quiz->course, $user->id)->instances['quiz'][$quizid] ?? null;
        $round->quiz = $quiz;
        $round->cm = $cm;
        return $cm && $cm->uservisible && $cm->get_course()->visible
            && is_enrolled($cm->context, $user, 'mod/quiz:attempt', true)
            && (!$quiz->timeopen || $quiz->timeopen <= $this->now)
            && (!$quiz->timeclose || $quiz->timeclose > $this->now);
    }

    /**
     * Write the message in the language and time zone of the person.
     *
     * @param \stdClass $user
     * @param \stdClass[] $rounds
     * @return \core\message\message
     */
    private function message(\stdClass $user, array $rounds): \core\message\message {
        $text = fn(string $key, $a = null) => get_string_manager()->get_string($key, 'quizaccess_spaced', $a, $user->lang);
        $format = get_string_manager()->get_string('strftimedaydate', 'langconfig', null, $user->lang);
        $language = force_current_language($user->lang);
        $plain = [];
        $html = [];
        foreach ($rounds as $round) {
            $a = (object)[
                'quiz' => format_string($round->quiz->name, true, ['context' => $round->cm->context, 'escape' => false]),
                'course' => format_string($round->cm->get_course()->fullname, true, [
                    'context' => \context_course::instance($round->quiz->course), 'escape' => false,
                ]),
                'round' => $round->number,
                'closes' => userdate($round->closes - 1, $format, $user->timezone),
            ];
            $key = $round->toldopen ? 'messagelast' : ($round->closes ? 'messageuntil' : 'messageopen');
            $link = new \moodle_url('/mod/quiz/view.php', ['id' => $round->cm->id]);
            $plain[] = $text($key, $a) . "\n" . $link->out(false);
            $html[] = \html_writer::tag('p', s($text($key, $a)) . \html_writer::empty_tag('br')
                . \html_writer::link($link, s($a->quiz)));
        }
        force_current_language($language);
        $one = count($rounds) === 1;
        $overview = new \moodle_url('/mod/quiz/accessrule/spaced/overview.php');
        $closing = (bool)array_filter($rounds, fn($round) => $round->toldopen);
        $subject = $one
            ? $text($closing ? 'subjectlast' : 'subjectopen', $a->quiz)
            : $text('subjectmany', count($rounds));
        $message = new \core\message\message();
        $message->component = 'quizaccess_spaced';
        $message->name = 'round';
        $message->courseid = $one ? $rounds[0]->quiz->course : SITEID;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = implode("\n\n", $plain) . "\n\n" . $text('messagefooter') . "\n" . $overview->out(false);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = implode('', $html)
            . \html_writer::tag('p', \html_writer::link($overview, s($text('messagefooter'))));
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = $one ? $link->out(false) : $overview->out(false);
        $message->contexturlname = $one ? $a->quiz : $text('overview');
        return $message;
    }
}
