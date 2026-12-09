---
name: bug-hunt-areas-fediverse-settings-fold
description: Bug hunt of Site Settings > Fediverse's folded rows (2026-12-09): the Deliveries line while the account is off and after the 30-day cleanup fixed; what read clean, what was left
module: fediverse_settings_fold
---

## Which area and files?
- `includes/fn/fediverse_settings_fold.php` (order, names, icons, each row's line and pill, the delivery pill, the list cut, "Show all N", the list rows) and the facts `includes/settings/fediverse.php` hands it; the row drawer `includes/settings/fold.php`. Test: `tests/settings_fediverse_fold_test.php`.

## What was fixed?
- Deliveries, account off: the row read "2 waiting" as if on its way, but `pg_ap_outbox_run()` sends nothing while the account is off. It now reads "2 waiting, not sent while the account is off"; the account row already says Off, so no attention. A failed delivery still asks for it.
- Deliveries, empty log: row and card said "Nothing has been sent yet", but sent and failed rows are removed after `PG_AP_DELIVERY_KEEP_DAYS` (30): a site that delivered last month read as never having sent. Both now say "Nothing was sent in the last 30 days" (`pg_fediverse_fold_deliveries_empty()`).

## What read clean?
- Row order, names, icons and tones; the row that opens (What is published while on with nothing chosen, Deliveries with a failure; else the account).
- Account: `@handle@host` from the stored handle and `HOSTNAME_SETTING`, as `pg_ap_site()` builds the actor; a switch on with an invalid handle reads Off, as the router serves nothing then. A never-saved row reads Off.
- What is published: only forms that still exist and folders that are public and offered are counted; a chosen folder that is not public is marked in the list and not counted. No role gate: the pane has none, and `pg_settings_folder_choice_ok()` is the Workspace and Recycle Bin rule, not a user's right.
- Followers and blocks: the count is every follower, not the 200 listed; blocks count accounts and servers. Links are verified actor ids. Every line has its Turkish.

## What was left, and why?
- "Try again" while the account is off says the delivery "goes out with the next scheduled job" (`fediverse.save.php`, outside this area): nothing goes out until the switch is on.
- A chosen folder that is archived is not drawn, so a save drops it from the choice; when it comes back it is no longer published. Whether an archived choice is kept is a behaviour question, not a fault of the row.
- Followers' "Show all N" counts the 200 listed (left by `bug-hunt-areas-settings-folds.md`; the drawer's line says only the newest are listed).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-settings-folds.md, docs/memory/workflow/bug-hunt-areas-fediverse.md
