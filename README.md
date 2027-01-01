# Spaced quiz rounds

> [!NOTE]
> A quiz that was passed once is easily forgotten, so this plugin brings it back after a while. There is no confirmed science
> behind the plugin, its ready-made plans or the way it moves the dates. It is made for fun.

The same Moodle quiz opens again after 2, 7, 21 and 60 days, and stays closed in between.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="Without the plugin a quiz is passed on 1 March and then there is nothing until June. With it the same quiz comes back five times between March and June, each time after a longer break."></picture>

Teachers choose a plan in the settings of a quiz. Students see a line with their rounds on the quiz page, and the day of the next one. The quiz, its questions and its grades work as always: the plugin only decides when a new attempt can begin.

## Somebody misses a round. Do they start again?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-missed-dark.svg"><img src="docs/images/scene-missed-light.svg" width="100%" alt="Two rounds are done and the third one opens on Tuesday. It stays open for a week and is not done. The dot becomes a gap, and the next round opens as planned. The line does not start again."></picture>

No, and nobody has to do anything. Whoever does enough rounds in time can have one missed round forgiven. Other students see nothing of it; there are no points and no ranking.

## Somebody is ill for a week

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-ill-dark.svg"><img src="docs/images/scene-ill-light.svg" width="100%" alt="The next rounds are on 9 May and 30 May. The student pauses for six days without giving a reason. Afterwards the rounds are on 15 May and 5 June."></picture>

The student clicks *Pause my rounds*, if the teacher allows pauses. In a class with the same dates for everybody the dates cannot move, so rounds of that time are left out instead.

## Somebody does badly

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-weak-dark.svg"><img src="docs/images/scene-weak-light.svg" width="100%" alt="A student reaches 40 percent in a round. The next round was planned after 21 days and now comes after 16. While the marks are hidden from the student, the next round stays at 21 days."></picture>

This happens by itself in the plan *Keep it fresh*, and can be made stronger or switched off in an own plan. The days in the picture are an example.

## The teacher wants other days in the middle of the term

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-change-dark.svg"><img src="docs/images/scene-change-light.svg" width="100%" alt="Two rounds are done and the next one is due in 3 days. The teacher sets the days to 2, 14 and 30 and ticks Change their plans too. The next round is now due in 10 days, and the two rounds stay done."></picture>

The teacher decides with one tick who gets the new days. An attempt that is running is never interrupted.

## And if one person needs something else?

Staff open *Rounds of the participants*. They can open the next round for one person today, or let a person or a group through at any time, with a reason. Tutors see their own groups only. The same page shows the average result of each question, round by round.

## What it cannot do

- It repeats a whole quiz. It does not choose single questions that somebody got wrong.
- With fixed questions, people see the same ones each time and may learn the answers by heart. Questions drawn at random from a category avoid that, and the form says so.
- The quiz needs enough attempts, and "last attempt" as grading method lets a weak round lower the grade. The form checks the first and warns about the second.
- Messages and calendar entries need cron. Without it, the quiz still opens on the right day.
- It has not been tried in real courses, and nobody has measured whether people remember more.

## How it was tried

A script played a term of 84 days with 120 made-up students and three quizzes. They came 1,317 times while the quiz was open and 10,267 times while it was closed, and each time the quiz page and the plan said the same. Opening a round for 2,000 people at once took the background tasks 27 seconds. All figures, and what was not tried, are in the [test report](docs/TEST_REPORT.md).

## Set it up

1. Copy the folder to `mod/quiz/accessrule/spaced` (from Moodle 5.1 on `public/mod/quiz/accessrule/spaced`) and run the upgrade.
2. Open the settings of a quiz, section "Extra restrictions on attempts", and set "Spread over several rounds" to "Yes".
3. Choose a "Plan": "Keep it fresh", "Exam in six weeks", "Yearly training" or "Own plan".
4. Set "Attempts allowed" to unlimited and "Grading method" to the highest grade.

Moodle 5.0 to 5.3. No other plugin, no outside service.

## Where to read on

| You want to | Page |
| --- | --- |
| Use it in a course | [For teachers](docs/teachers.md) |
| Understand the line on the quiz page | [For students](docs/students.md) |
| Install it, set rights, add plans for the site | [For administrators](docs/administrators.md) |
| Know why it works this way | [Design decisions](docs/design.md) |
| Repeat the tests | [Test plan](docs/TEST_PLAN.md) |
| Report a fault | [Support](SUPPORT.md) |

## Colophon

| | |
| --- | --- |
| Checks | [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-quizaccess_spaced/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-quizaccess_spaced/actions/workflows/ci.yml) |
| Release | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-quizaccess_spaced?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-quizaccess_spaced/releases), [changes](CHANGELOG.md) |
| Moodle | 5.0, 5.1, 5.2, 5.3 |
| Licence | [GPL 3.0 or later](LICENSE) |
