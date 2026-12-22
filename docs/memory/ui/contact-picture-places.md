---
name: contact-picture-places
description: Which places draw a contact's picture (file_id first, then contacts.image through pg_contact_image_address()): Edit User, ERP Linked Contact card, order view, header, chat, Workspace, account widget
module: contacts
---

## How does a screen draw a contact's picture?
- As Edit Contact does: the file of `contacts.file_id` first, with its change stamp (`pg_contact_picture_address()`, or `pg_file_stamped_address()` where the query already joined `files`), then `contacts.image` through `pg_contact_image_address()`. Never print `contacts.image` raw or with `PATH` put before it: it holds a full address (an Unsplash pick) or, on older rows, a bare file name.
- `pg_contact_image_address($image, $base)`: outside the panel pass `OUTPUT_PATH` as the base.

## Which places are these?
- Panel: Edit Contact, the Contacts list, the panel search, Edit User (`$identity_photo`) and its "Connected records" card (both `pg_person_contact_photo()`), the order view, the header's account menu (`pg_account_menu()`).
- ERP: the "Linked Contact" card of Add Account and Edit Account, from `erp_contact_summary()['picture']`. The side drawer of the Accounts list uses the same summary for the name only.
- Faces: `pg_chat_avatar_src()` (chat, Who is online on both dashboards), `ws_avatar_url()` (Workspace).
- Site: the account widgets (`widgets.php` `^^avatar_url^^`, `widgets_account.php`) and the comments widget.

## What was the symptom (#17662)?
- The ERP card read only `contacts.image`: a picture uploaded on Edit Contact was missing, and an Unsplash pick loaded `/https://…`. The account widget had both faults, the order view the second.
- Edit User, the header, chat and the Workspace printed the column as it is: a bare file name was asked for inside the software folder.

## Who may see the picture?
- Nothing is checked when the address is printed: the browser asks for the file and `get_file.php` applies the folder's access, on every screen alike.

Tests: `tests/contact_picture_places_test.php`, `tests/contact_picture_fallback_test.php`. Related: docs/memory/ui/deleted-picture-fallback.md, docs/memory/ui/contact-form-checks.md, docs/memory/platform/panel-picture-change-stamp.md
