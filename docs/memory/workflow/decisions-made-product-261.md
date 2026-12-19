---
name: decisions-made-product-261
description: Decisions made, product part 261 (2026-12-19): a course's enrolment day is the earlier of the first counting order and the first open, so lessons opened before a purchase stay open
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Which day is a course's enrolment day? (owner, 2026-12-19, agent channel poll 321, channel message 4320)
- Before: the day of the member's first counting order, else the day of the first open (`commerce/course-enrolment-day.md`). A learner let in by hand, by a form or for a trial who then bought the course had the timed lessons already opened closed again, until the new day plus each lesson's days (#16683).
- Offered: whichever is earlier, the first open or the first order; the first order's day as before. Owner: "İlk açılış ile ilk siparişten hangisi önceyse o".
- So: `pg_course_enrolment_day()` gives the earlier of the two days; with only one of them, that one. Opened lessons stay open. A seller who wants the timed flow to start anew at the purchase cannot have that. No schema: the day is still read from the orders each time (owner, 2026-11-05, #7204).

Related: docs/memory/commerce/course-enrolment-day.md, docs/memory/commerce/course-student-hunt.md
