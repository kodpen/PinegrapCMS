---
name: bug-hunt-areas-courses-admin
description: Bug hunt of the Courses screen admin side (2026-12-05): a lesson's stored quiz kept on offer, a quiz no longer one named; what read clean, what is left
module: courses_admin
---

## Which area was it?
- The Courses screen as the admin sees it: `view_courses.php`, `edit_course.php` and `includes/fn/courses_admin.php` (list, editor and its save, problems, learners list, CSV, Reset progress). PR #13713. The student side was read by #10601 (`commerce/course-student-hunt.md`).

## What was fixed?
- A lesson whose quiz page was no longer a quiz form (its quiz switched off) or was deleted showed "No quiz" in its "Quiz to pass" select while the lesson still asked the quiz, and the next save dropped the quiz unseen. The stored quiz stays on offer (`pg_course_quiz_choices()`, `pg_course_page_names()`).
- Such a lesson can never be done (no submission gets a score; with "Lessons in order" every lesson after it stays locked), and nothing named it. `pg_course_problems()` names it as `quiz_gone` ("Needs a look") on the list and the editor's summary.

## What was read and found clean?
- `pg_course_input()`: skipped rows, a page twice, days 0–3650, the score of a quiz lesson; the parallel lists of a row never shift.
- `pg_course_save()`: a page that is another course's lesson is refused; a lesson removed or whose page changed is deleted first (unique page key), kept lessons updated, new ones inserted.
- Learners: grants on the folder or a parent, members with progress, "n of m" over the counted lessons, enrolment day from the first complete or exported order granting the folder chain, else the first open; CSV cells through `csv_cell()`; Reset progress asks first and is token-checked.
- Escaping of names in the list, editor, notices and the reset question.

## What is left?
- A member whose private access to the folder has expired and who never opened a lesson is still listed and counted as a learner (the list reads every `aclfolder_rights` 1 grant, expiry not read). Members with progress whose access ended are listed on purpose, so whether an expired grant counts is a product question; not changed.
