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
 * Whose rounds a member of staff may see.
 *
 * With separate groups these are the members of the own groups. Somebody in no group sees nobody, and not everybody.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class people {
    /**
     * Groups to restrict to.
     *
     * @param \cm_info|\stdClass $cm
     * @param int $chosen group chosen on the page, 0 for all that are allowed
     * @return int[]|null null without a restriction, an empty list means nobody
     */
    public static function groups($cm, int $chosen = 0): ?array {
        $mode = groups_get_activity_groupmode($cm);
        if (!$mode) {
            return null;
        }
        $context = \context_module::instance($cm->id);
        $all = $mode == VISIBLEGROUPS || has_capability('moodle/site:accessallgroups', $context);
        $allowed = array_map('intval', array_keys(groups_get_activity_allowed_groups($cm)));
        if ($chosen) {
            return array_values(array_intersect($allowed, [$chosen]));
        }
        return $all ? null : $allowed;
    }

    /**
     * Query for the ids of the people that take part and may be seen.
     *
     * @param \cm_info|\stdClass $cm
     * @param int $chosen
     * @return array sql and named params
     */
    public static function sql($cm, int $chosen = 0): array {
        $groups = self::groups($cm, $chosen);
        if ($groups === []) {
            return ['SELECT id FROM {user} WHERE 1 = 0', []];
        }
        return get_enrolled_sql(\context_module::instance($cm->id), 'mod/quiz:attempt', $groups ?? 0, true);
    }

    /**
     * Whether one person is among them.
     *
     * @param \cm_info|\stdClass $cm
     * @param int $userid
     * @return bool
     */
    public static function can_see($cm, int $userid): bool {
        global $DB;
        [$sql, $params] = self::sql($cm);
        return $DB->record_exists_sql("SELECT 1 FROM ($sql) people WHERE people.id = :wanted", $params + ['wanted' => $userid]);
    }
}
