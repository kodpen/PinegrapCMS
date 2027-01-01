---
name: new-colleague-hunt
description: Bug hunt of a new colleague's first day on a running site: who lands in the panel, a right with nothing chosen, a raised member's bell, score links, what was read clean and what is left
module: panel_entry
---

## Who lands in the panel at the first sign-in?
- A User-role person let in by a record alone (booking staff row, coordinated volunteer programme, reviewed application programme) signed in to the site's My Account page with no link to the panel, though `welcome.php` opened for them. The sign-in landing, the site's toolbar and the password mails now ask `pg_panel_entry_by_record()` inside `pg_waiting_user_is_staff()` (#18656).
- It uses the menu's own checks, so nobody gains a screen: with no booking service there is no Bookings entry and no landing in the panel.

## What does the administrator read after saving a right that opens nothing?
- Create User and Edit User keep the save and add a warning (`pg_user_rights_warnings()`): Calendars on with no calendar, Contacts and Campaigns on with no contact group, the forms right on with no folder to edit, a start page in a private folder the user cannot view.
- Before, the save was green; the person had no menu entry, an empty list, or a refusal at every sign-in. Since #19339 the sign-in passes such a start page over (`start-page-passed-over.md`).
- Import Users, the API and the quick edit of the users list do not warn.

## Why does a member raised to staff start with a read bell?
- A new account is seeded with every kept notification as read; a raised member was not, and met months of old order notices as unread. Edit User, the quick edit of the users list, the API's user update and (since #24323) a role given on a card in the Workspace call `pg_notification_seed_user()` when `pg_panel_entry_open()` turns from no to yes.
- A right switched on counts as the role does: a User with no right has no panel (#18659).

## What was read and found sound?
- Every link one level below the menu for page, form, order, calendar, contact, ERP, Workspace and visitor roles: only the SEO score of Visitors led to a refusal (`visitors/visitors-pages.md`).
- A first page, calendar event and contact by the matching role; the menu screens of nine roles at 390 px.

## What is left as it is?
- Start here and the hints go by account age, so a member raised after 30 days sees neither (`ui/launch-journey-first-week-path.md`).
- Refusal texts do not say whom to ask.

Related: docs/memory/core/users-hunt.md, docs/memory/core/limited-role-panel-hunt.md, docs/memory/core/permission-columns.md, docs/memory/ui/launch-journey-first-week-path.md
