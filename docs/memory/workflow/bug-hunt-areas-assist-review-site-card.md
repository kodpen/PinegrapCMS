---
name: bug-hunt-areas-assist-review-site-card
description: Bug hunt of 2026-12-08 over review dates set by an assistant's job and the Site Settings card "Assistant jobs in flows": what was read, the one fault fixed, what was left
---

## What was read?
- `includes/workspace/assist_review.php` (kinds `review_date`, `record_review_date`: record read, check, write, undo, the drawer's date line) and `assist_site_card.php` (rows, posted names, the "Do not touch" drawer, "Stop all", the folded row), with their tests.
- Read only: `assist_site.php` (input, normalize, today, stop all, outside filter, ai share), `changes.php` (the date value kind, record read, check, stale check), `includes/fn/content_review.php` (save, write problem, sweep), `includes/settings/workspace_assistants.save.php` and `workspace_assistants.php` (order of the saves, the form id), `workspace_assist_find.php`.

## What was fixed?
- A review date for an item whose Content review person may no longer edit it (account disabled, role or folder rights taken away, before the daily sweep releases the person): the check passed, so the job proposed the date; on approval `pg_content_review_save()` refused with `person` and the card showed only "The review date could not be saved."
- Now `ws_assist_rd_check()` runs Content review's own write check (`pg_content_review_write_problem()`) with the kept person, through the pure `ws_assist_rd_problem()`, and refuses with "The person of this item on the Content review screen may no longer edit it. Choose another person there first." The write's failure shows the same sentence. Test: `test_workspace_flow_assist_review_refusals`.

## What was read clean?
- Date value kind (impossible dates refused, the zero date as empty), the stale check on `__review_on`, undo of a date and of an item that had none, the person and interval kept on a write, "Do not touch" types matching the gate (`record_review_date` is a `form` record, as the drawer's search gives), the card's posted names against `ws_assist_site_input()`, the admin-only fields and drawer, "Stop all" after the pane's save and disabled with no open job.

## What was left, and why?
- "Today" says "No job ran today" while a job started before midnight is still open or wrote changes today: the line counts jobs started today, as `ws_assist_site_today()` documents; a wording question, not a fault.
- `ws_assist_site_ai_spent()` counts the tokens of jobs started today, so a list job running across midnight puts its earlier tokens on the new day: in `assist_site.php`, outside this hunt's files to change, and small.
