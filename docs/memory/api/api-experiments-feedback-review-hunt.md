---
name: api-experiments-feedback-review-hunt
description: Bug hunt of the Site API's experiments, feedback and content review resources (2026-12-22): six faults fixed, what read clean, what was left
---

## What was fixed?
- `GET /feedback/responses` gave the user role `owner_user_id`: for a low booking or queue answer that is the staff member `staff_user_id` hides. Both are null for it now.
- `answers` was declared an object; the answer page keeps a list of question and answer. Now `array?`.
- A failed read gave an empty list and a summary of zeros with 200. Both routes answer 500 now.
- The dry run of `POST /content-review/{kind}/{id}` with `reviewed` told the stored or sent date, not the one the item ends with.
- `GET /feedback/summary` gave its rows in the order the database grouped them, months included. Now the Results screen's order.
- The experiments text said "significant below 0.05", but a few visits stay false since 2026-12-18. Text only.

## What read clean?
- Experiments: list, cursor, status and page filters, figures from the rollup, control and lift, names of binned pages, the moves, their dry run and 409s, scopes.
- Feedback: filters, cursor, contact rule, hidden recipient and hashes, month check, staff group gate and minimum, `survey_id` with its own kind, `total`, words.
- Content review: filters per role, the keyset over the branches and its cursor ids, a user-role caller's rows, partial writes and null, the person check, 404 and 503.

## What was left?
- An interval or a date sent alone is refused with 422 on `user_id` while the item's stored person has lost their rights and the daily sweep has not run: a behaviour choice, as `platform/content-review-hunt.md` says of the screen.
- The comments behind `words` still read as none when only their own query fails (`pg_feedback_report_comments()`).

Related: docs/memory/api/api-experiments.md, docs/memory/api/api-feedback.md, docs/memory/api/api-content-review.md
