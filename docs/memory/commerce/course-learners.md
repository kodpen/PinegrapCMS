---
name: course-learners
description: The course's learners list (edit_course.php view=learners): who is listed (grants on the folder or a parent), the "n of m" count over the counted lessons, CSV, Reset progress
module: courses_admin
---

## Who is listed?
- The view `edit_course.php?id=…&view=learners` (printed list `edit_course_learners`), and the Learners figure of the Courses list (`pg_course_member_ids()`).
- Every member with private access (`aclfolder_rights` 1) to the course's folder or a parent of it, the chain `check_private_access()` walks (`pg_course_member_acl_sql()` over `pg_course_folder_ids()`), and every member with progress rows.
- Before #13311 only a grant on the course folder itself counted: a member who bought a product opening a parent folder ("Academy") was missing until their first lesson was done.

## What does a row show?
- "Member" is the contact's name (`pg_person_name()`), the username when none is kept; the CSV and the search read the same. Before #20416 it was the username, which a checkout makes from the e-mail address.
- The enrolment day (`course-enrolment-day.md`), lessons done "n of m", last activity ("Not started yet" in quiet ink for a member who never opened a lesson) and the completion day.
- "Access ends on" (#22977): the longest right on the folder or one above it (`pg_course_access_ends()`): a day, "Ended on …" in a rose pill once it has passed, "No end date" (an editor or staff account too), "No access" when the right was taken away; empty when the course's folder is not private. Before, a paid student, one whose days were over and one refunded looked alike in the list and the CSV.
- "n of m" counts the lessons the member side counts (`pg_course_progress_lessons()`, draft ones included; `pg_course_learner_done_sql()`): a lesson whose page left the folder is in neither number. Before #13311 it was in both, so a completed member read "4 of 5".
- Search in the toolbar; "Download CSV" (`&csv=1`, cells through `csv_cell()`).

## What does Reset progress do?
- It asks first, then deletes the member's done, first-open and completion rows of the course: the certificate's code no longer checks, and a member given the folder by hand counts their days again from the next open.

## Tests?
- `tests/courses_admin_test.php`: the learner row, the CSV rows, the grant condition and the done sum.

Related: docs/memory/commerce/course-screen.md
