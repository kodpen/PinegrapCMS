---
name: course-changed-half-way-hunt
description: Bug hunt (2026-12-23) of a course changed while its students are half-way: lessons added, removed, re-ordered, another product, unpublished, quiz changed; what was fixed, read clean, left
module: courses_admin
---

## What did the hunt fix?
- Two lessons whose pages were exchanged in the editor, or a lesson removed and added again before the save, lost what every member had done of them: the save matched rows by line. A lesson is its page now: `pg_course_lesson_rows()` keeps the row of every page still in the course.

Related: docs/memory/commerce/course-screen.md, docs/memory/commerce/course-tables.md
