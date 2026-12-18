---
name: delivery-problems-hunt
description: Bug hunt of Orders › Delivery problems desk (2026-12-18): disabled assignees, an assignee who lost the right, the closing note at 500 characters; what read clean, what was left
module: delivery_problems
---

## Which hunt read the desk?
- `[iş] Bug hunt — Orders › Delivery problems desk` (2026-12-18): `includes/fn/delivery_problems.php` and `view_delivery_problems.php` in code and unit tests, the problem drawer opened on a sandbox. Earlier hunts of the tower: `delivery-tower-hunt.md`.

## What was fixed?
- Assignee and Assign to… offered disabled accounts (no `pg_user_enabled_sql()`): a problem given to one was worked by nobody.
- A problem whose assignee lost the orders right or was disabled: the list named them, the drawer said "Nobody yet", and saving only a note unassigned them, with an audit line nobody meant. `pg_delivery_problem_changes()` keeps a holder posted back unchanged; the select draws them as "<name> (no longer has access)".
- Closing a problem whose note was near 500 characters cut the closing note off. `pg_delivery_problem_note_clean()` shortens the earlier note with "…" so the closing note stays whole.

## What read clean?
- The token and the orders gate on every post; the settings save for Manager and up only; the `back` address (its query only, no open redirect); the bulk ids.
- `closed_at = 0` on every write, and "This problem is already closed." for one a pass closed meanwhile; a closed problem is never changed or reopened from the desk.
- Escaping of note, carrier and assignee in cells, drawer and audit; the audit fields (kind, assignee id, note, closing; no name or address).
- Sorting (numeric collator; kind and days by value), the 2,000-row cap, a deleted order or parcel in the list and the drawer, every text through `lang()`.

## What was left?
- A bulk close or assign over chosen rows of which some are closed says only how many were saved, not how many were skipped.

Related: docs/memory/commerce/delivery-problems-desk.md, docs/memory/commerce/delivery-tower-hunt.md
