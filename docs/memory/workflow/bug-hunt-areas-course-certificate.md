---
name: bug-hunt-areas-course-certificate
description: Bug hunt of the course gate and certificate (2026-12-06, #13870): the completion owed after the last lesson left is removed; what read clean
module: course_certificate
---

## Which area was it?
- The course gate in `get_page.php`, `course_action.php`, `includes/fn/course_blocks.php`, `certificate.php` and `includes/fn/course_certificate.php`, with their tests. PR #13870. Earlier hunts of the courses: `commerce/course-student-hunt.md` (#10601), `bug-hunt-areas-courses-admin.md` (#13713).

## What was fixed?
- A member who had done every lesson but the last, whose last lesson was then removed on the Courses screen or whose page left the course's folder, saw "Course complete" but never got the completion row: it was written only by a press, and a done lesson's "Mark as done" is disabled. So no certificate link, no `course.completed`, and the Courses list did not count the completion.
- Fix: `pg_course_complete()` (`includes/fn/courses.php`) holds the completion write and the event; `pg_course_mark_done()` and `pg_course_member_view()` call it, the view when `pg_course_view_owes_completion()` says every counted lesson is done and the row is missing. Tests in `tests/course_blocks_test.php`.

## What was read and found clean?
- The public check: a 48-bit HMAC signature compared with `hash_equals`; course, member and moment must match an existing completion of a course with "Certificate" on, so a reset, a deleted course or member, or a code of another course fails. The rate (20 per 10 minutes) is counted before the code is read, per address or IPv6 /64, and proxy headers are read only from trusted peers.
- The member's certificate page: refusal order, sign-in redirect, every value escaped, no-store and noindex headers.
- The press: same origin, token, rate, lesson in the folder, folder access not expired, open state and quiz score; it writes only `USER_ID`'s rows. The quiz score is computed by `custom_form.php`, never sent by the member.
- The gate: it runs after the private-folder check and before the PDF, RSS and page branches; a classroom page that is itself a closed lesson answers 403 with no loop; the notice text is escaped.

## What is left?
- Nothing became an issue.
