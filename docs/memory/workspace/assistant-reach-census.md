---
name: assistant-reach-census
description: Start file of census AR2: what the product, page, order, contact and file edit screens change beyond their ws_change_types() kinds, and how each screen saves
---

## What is the census for?
- Owner (2026-12-16) asked for proposals that reach past a record's simple fields. The architect writes the next steps of `plans/assistant-reach.md` from this list; nothing here is built.
- One file a screen: `assistant-reach-census-product.md`, `-page.md`, `-order.md`, `-contact-file.md`. Each lists the parts of the screen that no kind writes, with the function or file that saves them.

## Which kinds does a talk have today for these records?
- `ws_change_types()` (`includes/workspace/changes.php`): `product`, `stock`, `product_group` (members add/remove), `variant_set` (create), `order`, `contact`, `page`, `file`; read on 2026-12-16.
- Added by modules of an assistant's job: `page_text` (a design page's words), `translation`, `review_date`, `page_new`, `page_publish`, `product_new`, `record_new`, `form_new`, `comment`, `redirect` (`assist_*.php` beside it).
- A kind is written by `ws_change_write()`, which calls `ws_change_write_<kind>()` (workspace README, key rules).

## How does each screen save?
- Product: one function, `pg_pb_update_product()` (`product_builder.php`), reads the whole `$_POST` of the screen; the parts below are its helpers. No helper takes one field alone without a post.
- Page: one `UPDATE page` written inline in `edit_page.php` after its `pg_page_form_*` checks; no function holds it.
- Order: `view_order.php` has no form of fields: each button posts its own action, saved by its own function (`update_order()`, `process_order_cancellation()`, …).
- Contact: `edit_contact.php` builds the row with `pg_contact_form_columns()` (`includes/forms/contact_form.php`) and writes one `UPDATE contacts` inline.
- File: the File Manager's file window, `pg_explorer_handle_file_save()` (`includes/explorer/handle_file_window.php`), one request with name, folder, description, design flag, theme and contents.

## What does this mean for the next steps?
- A new field for a product, a page or a contact has no saving function to call for it alone: the step either writes it as the screen's inline code does (and keeps its checks), or first moves that code into a function both call.
- An order's actions already each have one function; a kind of action (as `erp_quote`'s `invoice`) fits them better than fields.
- Where the screen and the kind disagree, the code is what was read here; the plan's line "a file its name" is not so: the `file` kind keeps the name out, because a file's name is its address (comment above `'file'` in `ws_change_types()`).

Related: docs/memory/plans/assistant-reach.md, docs/memory/workspace/workspace-change-proposals.md
