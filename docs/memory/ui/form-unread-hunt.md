---
name: form-unread-hunt
description: Bug hunt of the unread form submissions (2026-12-18): the menu's Unread entry clears Not answered / Last 24 hours, the bell and deletes drop the kept count; what read clean and what was left
module: form_unread
---

## What was fixed?
- The main menu's Forms › Unread entry kept a Not answered (`answered=no`) or Last 24 hours (`recent=1`) left in the list's session, e.g. by the dashboard's Reply link: the count said 12, the list showed 2. `pg_form_unread_menu_url()` now sends `answered=any&recent=0`.
- The bell's Mark all read (and Mark read, Mark unread, Remove, Delete All) and deleting a submission left the Forms count kept in the session for up to a minute: the menu showed the old number and its Unread entry opened an empty list. They now call `pg_form_unread_forget()`.
- Test: `tests/form_unread_test.php` (`test_form_unread_menu_url`, `test_form_unread_forget`).

## What read clean?
- The count and the list share one condition (`pg_form_unread_condition()`) and one folder rule (`pg_submitted_form_list_access()`): a role-3 user without edit access to a form's folder neither counts nor lists it, as the bell's `pg_notification_form_visible()`; Designer and Manager (role < 3) see all.
- A submission moved to another form follows its new page's folder; one whose form page was deleted counts for role < 3 and is listed under `[All]` ("[PAGE DELETED]"), and is not counted for role 3 (no folder), the same on both sides.
- Read marks are a person's own (`notification_reads`); a row addressed to someone else never counts; Log in as user counts afresh (`pg_form_unread_kept()`).
- Opening in Edit Submitted Form marks read only for a person who manages that submission; a save (POST) marks nothing.
- Export, Delete All and paging/sorting follow the session `unread` filter; the toolbar toggle keeps `view=summary`.
- A count over 99 shows `99+` (`pg_menu_count_badge()`); the hover sentence is translated.
- Staff edits and Add a submission create no `form_submited` row, so they never count. A draft its sender finishes on the record page creates one, as a form sent in one go does (#20181).

## What was left, and why?
- A deleted submission kept its "A custom form was submitted" bell row, which opened a record that was gone. Fixed for every record kind after the hunt: `ui/bell-row-deleted-record.md`.
- Reading a submission over the API marks nothing read: the API acts for an app, and the read state is the person's in the panel.
- The list's default date type is Last modified while the entry's period starts at the oldest unread submitted time; since a record's last change is never before its submission, no row falls outside.
- No screen changed, so no sandbox run (390 px, dark): the fixes change only the entry's address and when the count is read.

Related: docs/memory/ui/main-menu-forms-unread.md, docs/memory/ui/notification-links.md
