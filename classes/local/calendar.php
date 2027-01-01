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
 * Calendar entries for the next round of each person.
 *
 * They follow from the stored rounds and are compared with them in the scheduled task. So every way to change a round,
 * also deleting a quiz or a person, ends with the right entries.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class calendar {
    /** @var string Marks our entries. People see them but cannot delete or move them. */
    public const COMPONENT = 'quizaccess_spaced';
    /** @var int Entries in one run at most. The next run goes on. */
    private const LIMIT = 5000;
    /**
     * Rounds that belong into a calendar.
     *
     * @return string
     */
    private static function wanted(): string {
        return "SELECT r.id, r.number, r.opens, p.userid, q.name, q.course, cm.id AS cmid
                              FROM {quizaccess_spaced_round} r
                              JOIN {quizaccess_spaced_plan} p ON p.id = r.planid AND p.state = :active
                              JOIN {quizaccess_spaced} s ON s.quizid = p.quizid AND s.enabled = 1 AND s.calendar = 1
                              JOIN {quiz} q ON q.id = p.quizid
                              JOIN {course_modules} cm ON cm.instance = q.id AND cm.visible = 1 AND cm.deletioninprogress = 0
                              JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                              JOIN {user} u ON u.id = p.userid AND u.deleted = 0
                             WHERE r.state = :next AND r.attemptid IS NULL AND r.opens > 0
                                   AND " . exemption::sql_not_exempt('p.quizid', 'p.userid');
    }

    /**
     * Compare entries and rounds.
     *
     * @return int entries changed
     */
    public static function update(): int {
        return self::remove() + self::move() + self::add();
    }

    /**
     * Take away entries whose round is over, paused or gone.
     *
     * @param bool $all every entry, before the plugin goes
     * @return int
     */
    public static function remove(bool $all = false): int {
        global $DB;
        $sql = 'SELECT e.* FROM {event} e WHERE e.component = :component';
        $params = ['component' => self::COMPONENT];
        if (!$all) {
            $sql .= ' AND NOT EXISTS (SELECT 1 FROM (' . self::wanted() . ') w WHERE w.id = e.instance)';
            $params += self::params();
        }
        return self::each($sql, $params, fn($event) => \calendar_event::load($event)->delete(), $all ? 0 : self::LIMIT);
    }

    /**
     * Take away the entries of rounds that are about to be deleted.
     *
     * @param int[] $roundids
     */
    public static function forget(array $roundids): void {
        global $DB;
        foreach (array_chunk($roundids, 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $sql = "SELECT e.* FROM {event} e WHERE e.component = :component AND e.instance $in";
            self::each($sql, $params + ['component' => self::COMPONENT], fn($event) => \calendar_event::load($event)->delete());
        }
    }

    /**
     * Move entries whose round has another date.
     *
     * @return int
     */
    private static function move(): int {
        $sql = 'SELECT e.id AS eventid, e.timestart, w.*
                  FROM {event} e
                  JOIN (' . self::wanted() . ') w ON w.id = e.instance
                 WHERE e.component = :component AND e.timestart <> w.opens';
        return self::each($sql, self::params() + ['component' => self::COMPONENT], function ($row): void {
            \calendar_event::load($row->eventid)->update((object)['timestart' => $row->opens], false);
        });
    }

    /**
     * Add the entries that are missing.
     *
     * @return int
     */
    private static function add(): int {
        $sql = self::wanted() . ' AND NOT EXISTS (SELECT 1 FROM {event} e WHERE e.component = :component AND e.instance = r.id)
              ORDER BY r.opens, r.id';
        return self::each($sql, self::params() + ['component' => self::COMPONENT], function ($row): void {
            global $DB;
            $user = $DB->get_record('user', ['id' => $row->userid], 'id, lang');
            $name = format_string($row->name, true, [
                'context' => \context_module::instance($row->cmid), 'escape' => false,
            ]);
            $strings = get_string_manager();
            $a = (object)['quiz' => $name, 'round' => $row->number];
            $link = new \moodle_url('/mod/quiz/view.php', ['id' => $row->cmid]);
            \calendar_event::create((object)[
                'name' => shorten_text($strings->get_string('eventname', 'quizaccess_spaced', $a, $user->lang), 250),
                'description' => \html_writer::link($link, s($name)),
                'format' => FORMAT_HTML,
                'eventtype' => 'user',
                'userid' => $row->userid,
                'courseid' => 0,
                'groupid' => 0,
                'modulename' => '',
                'component' => self::COMPONENT,
                'instance' => $row->id,
                'timestart' => $row->opens,
                'timeduration' => 0,
                'visible' => 1,
            ], false);
        });
    }

    /**
     * Values for the query of wanted rounds.
     *
     * @return array
     */
    private static function params(): array {
        return ['active' => plan::ACTIVE, 'next' => engine::NEXT];
    }

    /**
     * Do something with each row.
     *
     * @param string $sql
     * @param array $params
     * @param \Closure $do
     * @param int $limit 0 for all
     * @return int number of rows
     */
    private static function each(string $sql, array $params, \Closure $do, int $limit = self::LIMIT): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');
        // Read before writing: some databases do not like changes to a table that is still being read.
        $rows = $DB->get_records_sql($sql, $params, 0, $limit);
        array_walk($rows, fn($row) => $do($row));
        return count($rows);
    }
}
