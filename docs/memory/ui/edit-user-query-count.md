---
name: edit-user-query-count
description: Cost of opening Edit User: how many queries it runs with many calendars, contact groups, users and folders, and what is read once for all boxes
module: content
---

## How many queries does Edit User open with?
About 113, whatever the number of calendars, contact groups, users or folders (sandbox, 2026-12-26).

## What did it cost before?
One query a calendar and one a contact group for the tick of its box. A user account, second opening:

| Calendars | Contact groups | Before | Now |
|---|---|---|---|
| 206 | 541 | 858, 0.34 s | 113, 0.26 s |
| 6 | 41 | 158 | 113 |

## How are the ticks read?
`get_items_user_can_edit('calendars' or 'contact_groups', $user_id)` (`includes/fn/content.php`) reads what the account holds in one query, as for menus and regions; the screen asks that list. The count beside the panel still counts the boxes drawn, so a right on a deleted calendar or group is not counted. Create User ticks nothing and never asked.

Tests: `tests/edit_user_reads_test.php`. Related: docs/memory/ui/edit-contact-query-count.md, docs/memory/ui/user-form-untouched-names.md
