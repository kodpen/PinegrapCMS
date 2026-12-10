---
name: checkout-terms-checkbox
description: When submit_order.php asks for the old "I agree to the terms and conditions" checkbox (field terms): only when the checkout page has a Terms Page and its last draw carried the control
module: legal_documents
---

## When is the terms checkbox required?
- `submit_order.php` asks for the posted `terms` ("Agreement to the terms and conditions is required.") when `pg_checkout_terms_required()` says so: the express order or order preview page has a **Terms Page** and was not last drawn without the control.
- Nothing recorded for the page (an old session, a post no draw preceded) still asks for it.
- Before PR #14894 (issue #14889) a Terms Page alone was enough, so a classic Order Preview whose layout dropped the control refused every order.

## How does the server know the control was drawn?
- `pg_checkout_terms_note($page_id, $html)` keeps `$_SESSION['ecommerce']['terms_drawn'][page_id]` = `pg_checkout_terms_drawn($html)` (an `<input>` named exactly `terms`; `agree_terms` does not count).
- Called by the classic express order and order preview (`get_page_content.php`, before `pg_legal_documents_inject()`) and the designer order preview widget (`_render_system_widget_order_preview()`, after `$form->prepare()`; the widget drops `terms` when `has_terms` is false).
- Only a draw with a `submit_purchase_now` button is kept: an empty cart leaves the last record.
- The record is in the session, not a posted marker like `opt_in_displayed`, so removing a field from the form cannot skip a drawn control.

## What is left open?
- Whether the old terms control should step aside by itself when Legal documents are on (it links to a page, the distance sales contract boxes are added beside it) is a product question, not decided.

Related: checkout-legal-checkboxes.md
