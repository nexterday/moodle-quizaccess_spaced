# Design decisions

**The plugin only closes and opens.** It never changes attempts, grades, overrides or the settings of the quiz. Removing it leaves a normal
quiz behind. The price: the quiz has to allow enough attempts, and the form insists on it.

**A plan belongs to the person and keeps its own copy of the rules.** When a teacher changes the days in the middle of a term, people who
have begun keep the days they know, unless the teacher says otherwise. The price: two people in one class can have different days, and
staff need a page that shows who is where.

**Only the next round has a date.** Everything after it is worked out from the results to come, so the line on the quiz page says "about".
Writing down all dates at the start would look more certain than it is.

**The line never breaks.** A missed round is a gap and not a new start. Plans that start again at zero punish exactly the people who have
just been away. There are no rankings, and no message that counts what somebody is about to lose.

**A hidden result stays hidden.** After a weak round the next one comes sooner. That date would tell the result, so nothing moves while the
person may not see the marks. This covers the review options of the quiz and a hidden grade in the gradebook.

**The quiz page works out the plan itself.** The scheduled task does the same for everybody else, sends messages and keeps the calendar in
step. When cron stops, messages are missing, and no round opens late.

**Messages are grouped.** Somebody with five quizzes gets one message in the morning and not five. A round causes two messages at most.

**Staff who let somebody through have to write a reason.** It is the question that comes up months later. The log records that it happened, not
the reason itself.

**An edited backup is treated like a form.** Each value is checked when it is restored, and a round is only connected with an attempt of the same
person in the same quiz.
