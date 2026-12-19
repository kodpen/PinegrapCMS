---
name: course-student-hunt-2
description: Second bug hunt of the courses' student side (2026-12-19): a stale token after "Remember me" fixed, refusal words, right-to-left names on the certificate; what read clean; the enrolment day question
module: courses
---

## Which files did it read?
- `course_action.php`, `includes/fn/courses.php`, `includes/fn/course_blocks.php`, `assets/js/pg_course.js`, `certificate.php`, `includes/fn/course_certificate.php`, the gate's call in `get_page.php` (read only). The first hunt is `course-student-hunt.md`, the admin side `courses-admin-hunt.md`.

## What did it fix?
- A learner who kept a lesson open past the session's life was signed in again by "Remember me" in a new session with a new form token. "Mark as done" then answered 403 `token`, showed "Something went wrong. Please try again." and failed on every try until the page was reloaded. Now `pg_course.js` reads the view again for a fresh token and sends the press once more (`retryWithNewToken()`).
- A press refused for a session that ended (401 `sign_in`) now says "Sign in again to mark this lesson done."; one refused because the access ended (403 `access`) says "Your access to this course has ended." Both said "Please try again" before. Tests: `tests/course_blocks_js_test.php` (Node).
- A right-to-left name or course on the certificate and the public check is drawn with `dir="auto"`, so a trailing full stop or bracket stays at its end. Test: `tests/course_certificate_test.php`.

## What was left as a question?
- The enrolment day takes the first counting order over an earlier first-open row (`pg_course_enrolment_day()`, pinned by the test "an order wins over a first open"). A member given the folder by hand, by a form or a trial, who buys later gets a later day: timed lessons already open and not done close again. Taking the earlier of the two would keep them open; asked in the PR as a decision question, not changed.

## What was read clean?
- The open-lesson rule: noon of the enrolment day plus calendar days in the site's zone; day 0 opens at once; a negative day count is 0; a bad day counts from today; "Lessons in order" with a done lesson moved, inserted before or deleted.
- The enrolment day: cancelled and incomplete orders do not count; refunds keep the status; a form or gift grant has no order and counts from the first open; the first-open row is written once (INSERT IGNORE), two tabs write one row.
- The press: refusal order, token, origin and rate; a quiz counts the best completed submission, a draft never; two presses write one done row, one completion and one `course.completed`.
- The blocks: a visitor and a member without the folder or with an expired grant get names only; zero lessons give 0 % and never complete; every value is written with `textContent`; the page config's JSON escapes `</script>`.
- The certificate: the day in the site's zone, the code's signature and the check's rate before the code is read, a reset completion, a renamed or deleted course; export, erasure and a deleted account's rows (`pg_user_delete()`).
