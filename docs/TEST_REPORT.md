# Figures of the trial

Version 1.0.0, 1 January 2027. Moodle 5.3 with PostgreSQL in containers on a laptop (Apple M1 Max, 10 processors and 31 GB for all containers).
Other work was running on the same machine, so the times are on the slow side. The steps are in the [test plan](TEST_PLAN.md).

## A term (TP-90)

120 made-up students, three quizzes with different plans, 84 days, cron three times a day.

| | |
|:--|--:|
| Attempts | 1,317 |
| Times somebody came while the quiz was closed | 10,267 |
| Rounds done | 1,171 |
| Rounds missed | 395 |
| Missed rounds that were forgiven | 94 |
| Pauses | 24 |
| Messages | 1,869 |
| Cases in which quiz page and plan disagreed | 0 |
| Slowest background run | 1.1 s |

The staff page with these 120 students took 1.3 seconds to open. The results by question took less than 0.1 seconds.

## A lecture hall (TP-91)

One round opens for 2,000 people in the same minute.

| | Time | Reads | Writes |
|:--|--:|--:|--:|
| Make the plans | 5.8 s | 28,019 | 6,001 |
| Calendar entries | 2.2 s | 6,003 | 6,040 |
| Messages | 19.2 s | 72,009 | 6,040 |
| The same again, nothing to do | below 0.5 s | 17 | 1 |
| Decide whether one person may start | below 0.01 s | 10 | 0 |
| The line on the quiz page of one person | 0.4 s | 13 | 0 |

E-mail was off, so sending it comes on top of the messages.

## Not tried

- Real courses with real students.
- The Moodle App on a phone. What the app receives from the site was tested through the web service.
- Safari on an Apple device. The pages of students were opened in Chromium, Firefox 144 and WebKit, those of staff in Chromium.
