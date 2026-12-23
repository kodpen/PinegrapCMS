---
name: course-changed-half-way-hunt
description: Bug hunt (2026-12-23) of a course changed while its students are half-way: lessons added, removed, re-ordered, unpublished, another quiz or product; what was fixed, read clean, left
module: courses_admin
---

## What did the hunt fix?
- Two lessons whose pages were exchanged in the editor, or a lesson removed and added again before the save, lost what every member had done of them: the save matched rows by line. Now a page keeps its row (`pg_course_lesson_rows()`).
- A course sold through another product (or whose first product was deleted) lost its buyers' enrolment day, so open timed lessons closed again. The first open now keeps the day (`course-enrolment-day.md`).
- A lesson taken back to draft for a day left the course: whoever had done the others was completed for good, with certificate and `course.completed`. A draft lesson stays in the count, "Not available at the moment" (`course-tables.md`).
- A closed lesson sent the member to a classroom page that was a draft or in the Recycle Bin, a refusal without the reason. The notice is now given in place (`course-gate.md`).
- A member who completed the course and whose access ended had no link to the certificate left. "My courses" keeps the row and leads to it (`course-blocks.md`).
- The Courses screen said "Working" for an archived or binned folder and for a draft quiz, and that a draft lesson "is not closed" (`course-screen.md`).
- A quiz in the Recycle Bin was still offered and not named, though nobody can take it.
- "Mark as done" on a lesson taken off while it was open said "Something went wrong. Please try again."

## What was tried on the sandbox?
- All eight: twelve students through the whole story, old code beside new; the editor used by hand, drafts, bin, archive and the product change written in the tables.

## What read clean?
- A lesson added in the middle: done lessons stay done and open, "Continue" leads to the new one, a completed member keeps the completion and the certificate. A renamed page: links go by page id, names are read each time.
- Another quiz or a higher score: a lesson done stays done; one not yet pressed asks the new quiz and names the new score.
- The price and the length of access change no running access; an ended access shows lesson names only.
- Webhooks, flows, feedback, volunteer trainings and the contact's journey read the completion row, which no change of the lessons takes back. Courses send no e-mail and have no API resource of their own.

## What was left?
- Removing a lesson deletes its done rows at the save without asking; adding it later starts it from nothing.
- After a removal a member who has done all the rest reads "9 of 9" on the learners list without a completion day until they next open a page with a course block (#13870).
- More days, or a new lesson before the next one, close a lesson a member had open but not done: the rule as it stands.
- Learners who opened no lesson since this fix and have done none get their day from the next open when the product changes.
- What a refund takes back is read from the product as it is now (`product-access-grants-hunt.md`).

Related: docs/memory/commerce/course-screen.md, docs/memory/commerce/course-tables.md
