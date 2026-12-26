---
name: four-lists-query-count
description: What Courses, All Shipping Methods, Supplier feeds and All Verified Shipping Addresses cost to open (#20944): one query a table for all rows; why the learner count groups by the key
module: courses_admin
---

## What did the four lists cost, and what now?
- Sandbox, MariaDB 10.11 on the same machine, PHP's built-in server, every query of the request counted in the server's general log, CPU of the server process, median time of 30 requests. 1 row → 60 rows (8 → 67 shipping methods):

| Screen | Queries before | Queries now | CPU ms at 60 | Time ms at 60 |
|---|---|---|---|---|
| Courses (`view_courses.php`) | 58 → 741 | 52 → 52 | 27 → 13 | 70 → 23 |
| All Shipping Methods | 49 → 108 | 42 → 42 | 23 → 20 | 35 → 27 |
| Supplier feeds | 37 → 96 | 37 → 37 | 14 → 13 | 26 → 20 |
| All Verified Shipping Addresses | 102 → 102 | 41 → 41 | 20 → 20 | 31 → 26 |

- The seeded courses hold every problem the screen names, so Courses cost more than the census found (#20884, #20886). While the site has no drafts folder 287 of the 741 were one question, `SELECT draft_folder_id`; with one, 483 → 54.

## What is read once a list?
- Courses, `pg_course_list()`: the lessons (`pg_course_lessons_of()`), the folders a product opens (`pg_course_folders_with_product()`, one query more since #20940), the learners (`pg_course_member_counts()`), the folders, the pages' folders and drafts (`pg_course_problem_reads()`, handed to `pg_course_read_problems()`; without it that function reads its own course, as Edit Course does). The names of the pages a problem names: `pg_course_lesson_names()`.
- `pg_course_draft_homes()` asks for the drafts folder once, not for each page: `pg_page_draft_folder_id()` keeps only a folder it found.
- Shipping methods: `pg_shipping_method_list_zones_of($ids)`; `pg_shipping_method_list_zones($id)` asks it for one, so quick edit answers the same.
- Supplier feeds: `pg_supplier_feed_last_runs()`; each feed's newest run is looked up on the key (`feed_id`, `started_at`), the pull history is not read through. Edit Supplier Feed keeps `pg_supplier_feed_last_run()`.
- Verified addresses: one `GROUP BY state_id` for the counts of the State filter. The list is paged since (`ui/waybills-addresses-duplicate-paged-lists.md`), so its rows no longer weigh on the screen.

## Why does the learner count group by the key's order?
- 60 courses, 300,000 progress rows, 20,000 members on a parent folder: Courses took 1.05 s with a query a course, 2.4 s with one `SELECT DISTINCT CONCAT(course_id, ':', user_id)` (the texts are sorted in a temporary table), 0.23 s with `GROUP BY user_id, course_id`, the order of the primary key. Peak memory 36 MB before, 49 MB now.
- One query in place of many is not always faster: a merged read is timed with many rows too.

## How was "the same page" checked?
- The HTML of each list, every sort of the main columns both ways and the State filter, for an administrator, a manager, a user with only the store right and one with none, with 1 and 60 rows, with and without a drafts folder: the same but for clocks, form tokens and rows that tie in the sort, whose order the database never promised.
- Quick edits of zones, name, base rate, company and state: the same answers, refusals and stored rows. Edit Course and its learners: the same.
- `tests/four_lists_query_count_test.php` runs the file of each of the first three screens on a fake database with 1 and 40 rows and compares the queries.

Related: docs/memory/commerce/course-screen.md, docs/memory/platform/database-answers-slowly.md
