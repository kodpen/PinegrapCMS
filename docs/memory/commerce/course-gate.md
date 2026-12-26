---
name: course-gate
description: The course gate in get_page.php: a lesson not open yet sends the member to the classroom page with a one-time notice; the "Courses" switch reader; the first-open row
module: courses
---

## Where does the gate run?
- `get_page.php`, right after the access control switch: `pg_course_gate($page_id, $folder_id, $access_control_type)`. A member who got that far may see the folder; the gate only asks whether the lesson is open yet.
- It acts only with the "Courses" switch on, a signed-in member and a page of a private folder that is a lesson. A lesson in a public folder is a free preview and is never closed (Z7).
- A lesson whose page is not right in the course's folder gates nothing (`pg_course_lesson_in_folder()`, Z17); the Courses screen names it (`course-screen.md`).
- The decision is pure: `pg_course_gate_answer()` (switch, access type, lesson, lessons, done ids, enrolment day, today, may edit) over `pg_course_lesson_state()`. Tests in `tests/courses_test.php`.

## What does a closed lesson do?
- A 302 to the course's classroom page, in the language being drawn, with the notice in `$_SESSION['software']['course_notice']` (page id and its escaped HTML).
- The notice is read on the classroom page, where every lesson is listed, so it names the lesson (architect, 2026-11-17, agent channel message 7785): `"<lesson>" opens on <day>.` (`get_absolute_time()`, long date, site time zone) or `Finish "<before>" to open "<lesson>".` A lesson's name is its page title, else its page name. The 403 without a classroom page uses the same texts. Built by the pure `pg_course_gate_notice_text()`.
- The lesson to finish first is a link to its page (`pg_course_gate_notice_html()`), so a member sent back always has a way on (#20940). A lesson the gate would not open for this member is named without a link, and "Continue" leads to their first open lesson not done.
- The classroom page is never sent to itself, and a course without a classroom page, or whose classroom page is a draft or in the Recycle Bin (`_pg_course_page_path()` gives no address), answers 403 with the notice.

## How is the notice shown?
- `pg_course_notice_inject()` at the output tail of `get_page.php` (HTML page only), on the classroom page only, taken once. It calls `pg_page_cache_personal('course_notice')`.
- Markup: a `div.pg-course-notice` with `role="status"` right after `<body>`, its own scoped look (light, and dark under `data-bs-theme="dark"`), so it reads on a theme without Bootstrap. No close button: it is gone on the next load.

## Who writes the first-open row?
- The gate, for every member who is not an editor: the first open of a lesson writes it once (Z5), with the moment of their order, or now for the folder given by hand. A later order does not move the day (`course-enrolment-day.md`).

## Where is the "Courses" switch stored?
- `config_text` key `courses` (`PG_COURSE_SWITCH`): '1' on, missing off. `pg_course_switch_on()` is the one reader; the Features card's save writes it.
