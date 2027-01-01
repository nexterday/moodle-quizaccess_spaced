# For administrators

## Install, update, remove

Copy the folder to `mod/quiz/accessrule/spaced`, from Moodle 5.1 on `public/mod/quiz/accessrule/spaced`, and open *Site administration >
Notifications*. Moodle 5.0 to 5.3, PHP 8.2 to 8.4.

Removing the plugin deletes its tables and its calendar entries. The quizzes, attempts and grades stay, and every quiz behaves as before.

## Cron

Two scheduled tasks run every ten minutes:

| Task | What it does |
|:--|:--|
| Update the plans of spaced quiz rounds | Finds rounds that were done or have passed, and keeps the calendar entries in step |
| Tell people about open quiz rounds | Sends one message per person for all quizzes that are due, between 7:00 and 21:00 in the time zone of the person |

Without cron the quiz still opens and closes on the right day, because the quiz page works out the plan itself. Messages and calendar
entries are missing then, and the table for staff is out of date.

## Plans of the site

*Site administration > Plugins > Activity modules > Quiz > Spaced quiz rounds*, one plan per line:

```
Weekly practice | 7, 7, 7 | 3
Before the lab | 1, 1 | 0
```

Name, days between the rounds, and days a round stays open. Teachers find them in the list of plans. A quiz keeps its days when a line is
changed or removed.

## Rights

| Capability | Default | For |
|:--|:--|:--|
| `quizaccess/spaced:manage` | Editing teacher, manager | The settings in the quiz form |
| `quizaccess/spaced:viewreport` | Teacher, editing teacher, manager | Where people stand, within the own groups |
| `quizaccess/spaced:exempt` | Teacher, editing teacher, manager | Let people through, open a round early |

Students need `mod/quiz:attempt` and nothing else. Averages by question also need `mod/quiz:viewreports`.

## Backup, reset, privacy

- A backup holds the plan of the quiz, and with user data also the rounds and exemptions. Nobody gets a message about rounds that were open
  before the restore.
- Resetting a course with its quiz attempts removes the rounds. Exemptions go with the user and group overrides. Class dates move with the
  start of the course.
- The privacy tools of Moodle export and delete the rounds and exemptions of a person. Nothing leaves the site.

## For developers

The hook `\quizaccess_spaced\hook\before_next_round_planned` is called when the next round of a personal plan gets its date. A callback can
read the quiz, the person, the number of the round and the result of the round before, and set other days with `set_days()`. The result is
`null` while the person may not see it. Keep it that way: a date that follows a hidden result gives the result away.
