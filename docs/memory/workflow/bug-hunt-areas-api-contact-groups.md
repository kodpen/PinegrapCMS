---
name: bug-hunt-areas-api-contact-groups
description: Bug hunt of the external API contact groups resource (includes/api/resources/contact_groups.php, #13643): the delete of a group filled by rules fixed, what read clean
---

## What did the hunt read?
- `includes/api/resources/contact_groups.php` (list, get, create, update, both deletes, members read and change, refresh), its routes in `includes/api/schema.php` and `tests/api_contact_groups_test.php`, against `edit_contact_group.php`, `pg_panel_audience_refresh()` and the contact form's group save.

## What was fixed?
- A contact group filled by rules could never be deleted over the API: the delete counted every member, the rule-added ones too, and those cannot be taken out (`POST …/members` answers 409 `contact_group_by_rule`), so it answered 409 `contact_group_has_members` for good. The group's screen counts only rows whose `source` is not `rule`.
- Now `api_contact_group_holding_members_sql($id, $by_rule)` counts as the screen does (a link of a deleted contact never holds it), and the delete also removes a half-done pass's state file (`pg_audience_state_write($id, null)`), as the screen does. Tests in `tests/api_contact_groups_test.php`.

## What read clean?
- The user-role row rule (`api_contact_group_owner_filter()`, 404 outside), create from the manager role up only, name taken whatever its case, update keeping what was not sent, the opt-in write only for contacts in add of a subscription group, members put in only from contacts in reach, refresh gated as `audience_refresh`, the dry-run stops after every check.

## What is still open?
- A group filled by rules that still holds hand members cannot be emptied over the API: the members change refuses it and no route switches its rules off. The screen's way is to switch the rules off first. Not asked as a fault.
