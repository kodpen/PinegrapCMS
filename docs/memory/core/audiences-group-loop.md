---
name: audiences-group-loop
description: Contact group rules: a group naming itself is refused (#11789), a deleted group selects nobody, two passes of one group never run together (the per-group lock)
module: audiences
---

## Which rule is refused?
- One whose "Contact group" conditions reach the group itself, directly or through the rules of other dynamic groups: `pg_audience_group_loops($id, $rules, pg_audience_dynamic_rules())` (pure walk, nested sets included; a hand group ends the walk).
- Edit Contact Group refuses the save on the Fill this group by rules switch, and the API answers 422 (both through `pg_audience_save_refusals()`); the recompute treats a stored one as a failed run (null, nothing written, waits its hour; the API refresh answers 500, the panel 409).

## Why?
- "Not in this group" added every contact on one pass and removed them all on the next, starting the joined flows and campaign profiles for everyone every two hours (#11789).

## What does a rule naming a deleted group select?
- Nobody, for "is in" and "is not in" alike. The delete (panel or `DELETE /contact-groups/{id}`) removes the group's xref rows but leaves its id in other groups' rules.
- "Is not in" was a plain `NOT IN` its rows, so once they were gone it selected every contact and mailed them all. It now also needs `EXISTS` on `contact_groups` (`pg_audience_sql_condition()`, case `group`).
- Same reading as the decided offer side (`workflow/decisions-made-product-226.md`): a condition on a deleted group applies to nobody. Test: `test_audiences_not_in_a_deleted_group_selects_nobody`.

## Can two passes of one group run at once?
- No: `pg_audience_recompute()` takes `GET_LOCK` on `pg_audience_lock_name($id, $database)` (database hashed in, under 64 characters) and reads the cursor inside it, then runs `pg_audience_recompute_pass()`.
- A run that finds the lock taken answers `pg_audience_busy_answer()`: not done, nothing changed, so the job ends its turn and Refresh now asks again.
- Before (#11789), the job tick and Refresh now or the API refresh read the same page and both inserted its rule rows (the xref has no unique key): two rows and two joined announces per contact.

## Tests?
- `tests/audiences_rules_test.php` (`test_audiences_group_loops`), `tests/audiences_recompute_test.php` (lock name, lock before the pass, busy answer).
