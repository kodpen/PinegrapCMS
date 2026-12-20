---
name: main-menu-hunt
description: Bug hunt of the panel's main menu (2026-12-20): entries for people a screen admits without the usual row, the form field screens' active row, Ctrl+D in a Mac text field; what read clean, what was left
module: output
---

## What was fixed?
- The order reports' Customers and Referrals screens were in the Visitors panel only: a store user or a reports-only user without the visitors right had no way to them, and no row lit there. Now beside All Order Reports in Orders (10) or Order Reports (15) (`pg_menu_customer_reports_row()`).
- A role 3 booking staff member without calendars, and a volunteer coordinator without contacts, had no entry for the screen that admits them: the Calendars and Contacts rows are built as one link for them (`pg_menu_row_add_entries()`).
- The form field screens (`view_fields.php`, `add_field.php`, `edit_field.php`, `preview_form.php`) lit Forms for a product's form and Pages for a variant set's template or any field opened by id. They light the form's owner: Pages, Products or Catalog Manager (`pg_menu_form_fields_row()`).
- On a Mac, Ctrl+D in a text field (forward delete) toggled the menu; it is left to the field (`pgCtrlKeyEdits()`).
- Tests: `tests/menu_entry_paths_test.php`, `tests/menu_ctrl_d_mac_test.php`.

## What read clean?
- Every entry of Pages, Calendars, Forms, Visitors, Contacts, Users, the store rows, Page Design Studio and Other, ERP against its screen's gate; ERP's cash, settings and read-only branches.
- The counts (Forms, Communication, Orders, Products, ERP, Workspace, flows, chat): each inside its row's gate, one bounded count.
- The three wide states and the cookie across a reload, Ctrl+D through them, the 390 px drawer (height, scroll, focus on open, Escape back then shut), light and dark, on the sandbox.
- `pg_menu_row_opens_panel()`, `pg_menu_other_markup()` and the nested panel's way back by Escape, `markMenuCurrent()`'s scoring.

## What was left?
- The Dashboard row leads a role 3 user whose only way in is a booking staff link, a volunteer programme or an application review to "Access denied": `welcome.php`'s gate does not name them (a `bug` issue).
- Content review and Comments admit every panel user but sit in the Pages row, which a role 3 user without folder rights does not get.

Related: docs/memory/ui/main-menu-entry-gates.md, docs/memory/ui/main-menu-overview.md
