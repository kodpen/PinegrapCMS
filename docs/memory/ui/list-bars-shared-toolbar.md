---
name: list-bars-shared-toolbar
description: Forms, Contacts, Users, Accessibility report, Database engine (#13285) and Subscriptions (#13397) draw their list bar with pg_screen_toolbar(): which control is in which slot, the phone rows they give
module: output
---

## Why do these screens no longer write their bar by hand?
- Issue #13285: a hand-written `nav#button_bar` wrapped every control onto its own line below 768 px. At 360 px Forms' bar was 389 px (the first record 548 px down), Contacts 303, Users, Accessibility report and Database engine 162.
- Through `pg_screen_toolbar()` each is the two phone rows of `screen-toolbar-phone-rows.md`: Forms, Contacts and Users 91 px, Accessibility report and Database engine one tools row of 50 px.
- Issue #13397: Subscriptions' list bar (`view_subscriptions.php`) took four rows, 166 px at 360 px (205 with a filter). Now a head row (the search) and one scrolling tools row: 88 px; from 768 px up 87 px as before.
- Mail queue (`mail_queue.php` only redirects to Sends, `messages_sends.php`) and Auto Dialogs already used the helper: #13303 fixed them.

## Which control goes in which slot?
- Forms: primary the Create menu (`pg_submitted_form_create_button()`); secondary Find missing coordinates and the Import / Export / Excel / Delete All Forms form; search the field, Sort, Custom Form, Unread, Not answered, Unpaid, Advanced Filters; view the period navigator.
- Contacts: primary Create (out of `#export_form`, or it could not lead the head row); secondary the export form (Import, Export, Excel, Merge, Delete All Contacts); search the field, Show Contact Groups, Sort, the view and group selects, Advanced Filters; view the period navigator.
- Users: primary Create, secondary Import, search the field, Sort and the view select.
- Accessibility report: secondary the four buttons; search the Automatic check filter (no field, so a tools row only). Database engine: secondary the four buttons.
- Subscriptions: search the list's search field, then the GET filter form (status, Next charge from/to, Customer name or e-mail, Filter, Clear); no primary. Its Clear link is `pg-button pg-button-ghost`.
- The slots keep the wide bar's old order (the period navigator last, after the filters): from 768 px up it looks as before.

## What look did the move fix?
- Contacts' and Users' Create is `pg-button pg-button-fill`, their text buttons and the Accessibility report's and Database engine's `pg-button pg-button-ghost` (`look-shared-buttons.md`); the Contacts groups toggle a `.pg-icon-button`.
- Database engine's `$engine_button` takes a `pg-button…` class as is; any other class keeps the row buttons' `btn btn-sm` prefix.
- The `flex-wrap` on the Import/Export button groups is gone: in the scrolling tools row it would let the group break onto two lines.

Pinned by `tests/list_bar_phone_rows_test.php`.

Related: docs/memory/ui/screen-toolbar-phone-rows.md, docs/memory/ui/admin-screen-toolbar.md
