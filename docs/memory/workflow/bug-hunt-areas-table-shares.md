---
name: bug-hunt-areas-table-shares
description: Bug hunt of Workspace table shares (wtable_shares.php, 2026-12-05): what was fixed, what read clean, what was left
---

## Which area and files?
- A workflow table shared with a person (view or edit) or a channel (view): `includes/workspace/wtable_shares.php`, its share card on `workspace_wtables.php`, the share routes of `api_wtables.php`; tests `tests/workspace_wtable_shares_test.php`.
