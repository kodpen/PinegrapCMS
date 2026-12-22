---
name: long-names-hunt
description: Bug hunt of long names and texts (2026-12-22) in the panel, the Workspace and on the site: the seven faults fixed, how it was measured, what read clean, what was not tried
---

## What was fixed?
- The save: a marketplace address over 50 characters, a designed checkout's address, the address book and the profile (`commerce/address-text-lengths.md`).
- The look, a name without a space widening the page: the contact groups of Edit Contact (`[data-pg-contact-group] label`), the Decision Timeline's channel and person (`.ws-tl-channel`, `.ws-tl-who`), the writer in the dashboard's Comment Moderation (`.pg-dash-bubble-who`).
- The channel's More menu (`.ws-head-menu`) was 408 px wide on a 390 px phone, so its check marks stood past the edge: it keeps to the window and an entry wraps.
- Test: `tests/long_names_css_test.php`.

## How was the save measured?
- Every box of a screen filled to its own `maxlength` (300 characters where it had none) with Turkish letters and an emoji, the form sent, the database's general log kept; then each INSERT and UPDATE run again in a strict session inside a transaction, where a cut text answers "Data too long for column".

## What read clean on the save?
- 58 create and edit screens of the panel, the ERP's included: no column cut anything, though a screen that refused the form for another field (an amount, a date) wrote nothing. The quick edit of the lists (`*_list_edit.php`) and the Workspace's boxes carry their columns' lengths (read).
- Copies and generated names: `get_unique_name()`, `pg_calendar_event_copy_name()` and the template copy cut the base, not the suffix (read). The contact, user, product and tracking number imports name a row whose value is too long (read).

## What read clean on the look?
- Names of 50 to 120 characters, with and without spaces, in 70 list, edit and Workspace screens at 1440 and 390 px, light: no page but these and Edit Product wider than its window and no button outside it. Menus, dialogs and drawers opened on 12 of them at both widths.

## What was not tried?
- The dark theme, the Page Design Studio, the Artifact Canvas, the guest room, e-mails and printed documents with long names; a product's own page on the site; amounts over 21,474,836.47 (the orders' integer columns).
- A payment gateway's own limits on a buyer's name.
- Left as issues: a long option label widening Create and Edit Product (#17952), address columns of 50 characters (#17946), a custom form's answer longer than the contact's column (#17947), a sign-up e-mail over 100 characters (#17948).

Related: docs/memory/ui/name-length-refusal.md, docs/memory/ui/min-w-0-class.md
