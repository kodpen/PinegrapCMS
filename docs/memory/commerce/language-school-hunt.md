---
name: language-school-hunt
description: Bug hunt of a language school in Poland (2026-12-25): placement test, an evening group with a waiting list, online lessons and homework, the office's lists; what was fixed, read clean, left
module: event_tickets, form_finish, courses_admin, course_blocks
---

## Which story was walked?
- The Online Courses template on a sandbox: English, złoty, Europe/Warsaw, dates day first. A placement test begun on a phone and finished later, and taken twice; two groups as calendar events of 24 evenings whose dates share their places; the last place, the waiting list, a student who stops in the third week; online lessons, homework and its answer; the door's list, the learners list.

## What was fixed (#20416)?
- A place in a series with shared places was written with its first evening alone in the cart, at the checkout, on the order, in its e-mail and on View Order. Whoever joined in the third week read a day that had passed. `pg_calendar_event_reserved()` (`includes/fn/event_tickets.php`) gives the first and the last date, as the ticket does; an order line asks it, never `get_calendar_event()`.
- A test finished in a second sitting said only "The form has been completed.", also at 20 % (`designer/custom-form-quiz.md`).
- A test that was not passed never reached the bell or "Unread": the request ended before the row was written.
- The learners list and its CSV named usernames (`course-learners.md`).
- "Opens on January 1, 2027" on a day-first site (`course-blocks.md`).
- My Assignments explained a status "Submitted" that no badge says (`designer/design-template-courses-pages.md`).

## What read clean?
- The last place gone while another was at the checkout: the line leaves the cart with the reason. The waiting list's one e-mail after a cancel, for a series that has begun too.
- Two evenings a week as a daily repeat with two weekdays; the group's list at the door on any evening.
- Lessons in order and by day; a project with a file, the instructor's answer and its e-mail; tax and totals in złoty.

## What was left?
- The classic receipts, the classic order page and Print Order still name the first evening alone: they read the event themselves.
- A quiz has one pass mark: several levels by score need a form for each. A test passed in a second sitting does not show the form's confirmation.
- The Submitted Forms list has no Quiz Score column; the export and the record have it.
- An offline paid place cannot be given back in part: Record a Return takes shipped lines, the refund dialog a payment service. The way is a cancel and a new order, for a change of group too.
- A course bought for five employees opens for the buyer alone. A reminder of a series goes before its first date only.
- ł is still not found as l in searches (`central-eastern-europe-shop-hunt.md`).
- Not walked: instalments, the sibling discount, a firm's invoice, a card payment, the certificate.

Tests: `tests/event_ticket_series_test.php`, `tests/form_finish_test.php`, `tests/form_quiz_test.php`, `tests/courses_admin_test.php`, `tests/course_blocks_js_test.php`.

Related: docs/memory/commerce/event-tickets-series.md, docs/memory/commerce/yoga-studio-hunt.md
