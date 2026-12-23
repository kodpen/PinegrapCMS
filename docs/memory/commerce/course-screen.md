---
name: course-screen
description: The Courses screen (view_courses.php, edit_course.php): switch and menu link, who opens it, lessons and their save, problems named (Z17), learners, CSV, Reset progress
module: courses_admin
---

## Where is it, and who opens it?
- Site Settings, Features, card "Courses" (`pgset-courses`): the switch `courses` in `config_text`, saved by `pg_course_switch_save()`. Off on every site.
- With the switch on, the Pages menu shows "Courses" to managers and above (role < 3, `pg_course_staff_allowed()`); both screens call `validate_area_access($user, 'manager')` and answer an error while the switch is off or the tables are missing.
- Help: both screens open `pages#courses` (`get_help_url.php`), a section pinegrap.com does not have yet.
- Architect (2026-11-17): managers and above, on both screens and the menu row (managers already manage folder access and members).

## What does the list show?
- `view_courses.php`, a printed list (`pg_list_table_printed()`, name `view_courses`): course, folder, lessons, learners (link to the learners view), completions and a state pill: Working (teal), Needs a look (amber), Closes nothing (rose). The problems are written under the course's name.

## How is a course edited?
- `edit_course.php`: name, private folder (only folders whose access, own or inherited, is private), classroom page, "Lessons in order", "Certificate"; a plain table of lessons (page, days after enrolment, quiz form, score needed), add, remove, move up and down. Page selects offer every private folder's pages and the script shows only the chosen folder's.
- A stored folder no longer private stays on offer as "<name> (not private)" (`pg_course_folder_choices()`, #16086; `courses-admin-hunt.md`).
- A page the course already uses stays on offer wherever it sits now (`pg_course_folder_pages()`), so a lesson whose page left the folder is not emptied and dropped by the next save.
- Likewise a quiz a lesson already asks stays in its "Quiz to pass" select when its form is no longer a quiz or its page was deleted (`pg_course_quiz_choices()`): before #13713 the select showed "No quiz" and the next save dropped the quiz unseen.
- The lessons table (`.pg-course-lessons`, `backend.src.css`): from 768 px fixed columns, the days and score columns as wide as their heading on one line (architect, 2026-11-17); below it each lesson stacks under its labels (page, quiz, days and score, buttons), nothing scrolled sideways at 390.
- `pg_course_input()` (pure) reads the parallel lists `lesson_id[]`, `lesson_page[]`, `lesson_days[]`, `lesson_quiz[]`, `lesson_score[]`; a row without a page is skipped; a page twice, days outside 0–3650, a quiz without a score from 1 to 100 are refused.
- Each row posts one value to every list (`pg_course_lesson_row_html()`): a no-quiz score is read-only, never disabled (a disabled field is not posted).
- `pg_course_save()` refuses a page that is another course's lesson and names that course. A page still in the course keeps its row and its done rows, whichever line it came back in (`pg_course_lesson_rows()`); a row whose page left the course is deleted with its done rows first (the page key is unique), then the kept ones are updated and new ones inserted.
- Delete removes the course, lessons and progress rows; folder, pages and access stay.

## Which problems are named? (Z17)
- `pg_course_problems()` (pure): folder deleted, folder not private (these two close nothing), no lessons, no classroom page, classroom page outside the folder, a lesson whose page left the folder or was deleted, a lesson whose quiz page is no longer a quiz form or was deleted (`quiz_gone`: no submission gets a score, so no member can do it).
- A lesson counts only when its page sits right in the course's folder (`pg_course_lesson_in_folder()`); the gate in `pg_course_gate()` lets any other page through.

## What is the learners list?
- The view `edit_course.php?id=…&view=learners`, with "Reset progress": `course-learners.md`.

Related: docs/memory/commerce/course-tables.md, docs/memory/commerce/course-gate.md
