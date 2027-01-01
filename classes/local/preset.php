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
 * Ready-made plans, each named after a situation.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class preset {
    /** @var string Name of a plan whose values were chosen one by one. */
    public const OWN = 'own';

    /**
     * All presets with the values they set.
     *
     * @return array name => distances, windowdays and for some the way to begin
     */
    public static function all(): array {
        return self::built_in() + array_map(fn($plan) => array_diff_key($plan, ['name' => 1]), self::site());
    }

    /**
     * Plans that come with the plugin.
     *
     * @return array
     */
    private static function built_in(): array {
        return [
            'fresh' => ['distances' => '2, 7, 21, 60', 'windowdays' => 7] + self::defaults(),
            'exam' => [
                'distances' => '5, 9, 11, 14',
                'windowdays' => 5,
                'startmode' => settings::START_EXAM,
                'adapt' => 'off',
            ] + self::defaults(),
            'yearly' => [
                'distances' => '365, 365, 365, 365',
                'windowdays' => 30,
                'adapt' => 'off',
                'milestone' => 0,
                'pauses' => 0,
            ] + self::defaults(),
        ];
    }

    /**
     * Values of everything beside the dates, unless a plan says otherwise. An own plan begins with them too.
     *
     * @return array
     */
    public static function defaults(): array {
        return [
            'adapt' => 'gentle',
            'missed' => settings::MISSED_GOES_ON,
            'milestone' => 3,
            'reward' => 'forgive',
            'pauses' => 2,
        ];
    }

    /**
     * Names for the menu of the form.
     *
     * @return string[] key => name
     */
    public static function menu(): array {
        $menu = [];
        foreach (array_keys(self::built_in()) as $key) {
            $menu[$key] = get_string('preset_' . $key, 'quizaccess_spaced');
        }
        foreach (self::site() as $key => $plan) {
            $menu[$key] = format_string($plan['name'], true, ['context' => \context_system::instance()]);
        }
        return $menu + [self::OWN => get_string('preset_own', 'quizaccess_spaced')];
    }

    /**
     * Plans that the site has added. The key follows from the name, so the days of a plan can be changed later.
     *
     * @return array key => name, distances, windowdays and the rest
     */
    private static function site(): array {
        $plans = [];
        foreach (self::lines((string)get_config('quizaccess_spaced', 'plans')) as $line) {
            if ($plan = self::parse($line)) {
                $plans['site' . substr(sha1($plan['name']), 0, 12)] = $plan + self::defaults();
            }
        }
        return $plans;
    }

    /**
     * Lines of the site setting that are not empty.
     *
     * @param string $text
     * @return string[]
     */
    public static function lines(string $text): array {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), fn($line) => $line !== ''));
    }

    /**
     * Read one line such as "Weekly | 7, 7, 7 | 3".
     *
     * @param string $line
     * @return array|null name, distances and windowdays, null when it cannot be read
     */
    public static function parse(string $line): ?array {
        $parts = array_map('trim', explode('|', $line));
        if (count($parts) !== 3 || $parts[0] === '' || !schedule::parse($parts[1]) || !preg_match('/^\d{1,3}$/', $parts[2])) {
            return null;
        }
        return ['name' => $parts[0], 'distances' => $parts[1], 'windowdays' => (int)$parts[2]];
    }
}
