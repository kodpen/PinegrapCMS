---
name: course-enrolment-day
description: A course's enrolment day: the earlier of the first counting order granting the course folder (or a parent) and the member's first progress row; kept when the product changes
module: courses
---

## What is the enrolment day?
- The earlier of two days: the member's first counting order (status complete or exported) with a line that opens the course's folder, and the first-open row. Either one alone gives its own day; neither gives ''. Cancelled and incomplete orders do not count, even when earlier than the open.
- Owner (2026-12-19): whichever is earlier, the first open or the first order. A student put on the course by hand, by a form or for a trial, who studied and bought later, should not lose the timed lessons already open.
- Before this, a counting order always won over an earlier first open: the later purchase day closed lessons the student already had open.
- A line sold on pre-order counts from the day it opened, and not at all before (`preorder-file-opens-on-its-day.md`); the learners list still takes the order's day.
- No row names an order: owner (2026-11-05, #7204) refused a grants-per-order table, so the day is read from the orders each time.

## What when the course is sold through another product?
- The orders are read through their products as they are now: an order whose product no longer opens the folder, or was deleted, is not found. So the member's first open of a lesson keeps the order's moment in the first-open row (`pg_course_record_first_open()`), and a member without that row counts from their earliest progress row (`since` of `pg_course_member_progress()`).
- Before, the day of every such buyer was gone and began anew at their next open: timed lessons they were reading closed again.

## Which order line opens the course's folder?
- One whose product has a private access grant on the course folder or on any parent of it, the way `check_private_access()` walks the parents (#10623).
- Before #10623 only a grant on the course folder itself counted: a member who bought an "Academy" product, with the course in a subfolder, got the day of the first open instead, so every lesson opened late.

## Where is it read?
- One pure function decides: `pg_course_enrolment_day()`, the day of `pg_course_enrolment_at()` (`includes/fn/courses.php`). The gate and course blocks call it through `pg_course_member_orders()` / `pg_course_member_enrolment_day()`; the learners list through `pg_course_learner_row()` in `pg_course_learners()` (`courses_admin.php`), whose "Enrolled" column and CSV show the same day.
- Both readers match `pg_course_grant_folder_sql(pg_course_folder_ids($folder_id))`; a change to one changes the other.
- `pg_course_folder_ids()` reads the folder tree once per request; the pure `pg_course_folder_chain()` walks it nearest first and stops at the root, a parent that names no folder, a loop, or after `PG_COURSE_FOLDER_DEPTH` (64) folders.
- An empty chain matches nothing (`1 = 0`). Tests: `tests/courses_test.php`, `tests/courses_admin_test.php`.
