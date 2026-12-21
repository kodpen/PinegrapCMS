---
name: checkout-terms-checkbox
description: When submit_order.php asks for the terms checkbox (terms or the designer express order's agree_terms): a checkout page with a Terms Page whose last draw carried a box
module: legal_documents
---

## When is the terms checkbox required?
- `submit_order.php` asks for the terms ("Agreement to the terms and conditions is required.", marked on `terms`) when `pg_checkout_terms_required()` says so: the express order or order preview page has a **Terms Page** and was not last drawn without the control.
- Either box agrees (`pg_checkout_terms_agreed()`): the classic `terms` or the designer express order widget's `agree_terms`. Before PR #PRNUM only `terms` counted, so a designer checkout with a Terms Page refused every order.
- Nothing recorded for the page (an old session, a post no draw preceded) still asks for it.
- Before PR #14894 (issue #14889) a Terms Page alone was enough, so a classic Order Preview whose layout dropped the control refused every order.

## How does the server know the control was drawn?
- `pg_checkout_terms_note($page_id, $html)` keeps `$_SESSION['ecommerce']['terms_drawn'][page_id]` = `pg_checkout_terms_drawn($html)` (an `<input>` named exactly `terms` or `agree_terms`).
- Called by the classic express order and order preview (`get_page_content.php`, before `pg_legal_documents_inject()`), the designer order preview widget (`_render_system_widget_order_preview()`, after `$form->prepare()`; the widget drops `terms` when `has_terms` is false) and the designer express order widget (both its paths, `widgets_cart.php`).
- Only a draw with a `submit_purchase_now` button is kept: an empty cart leaves the last record.
- The record is in the session, not a posted marker like `opt_in_displayed`, so removing a field from the form cannot skip a drawn control.

## What is left open?
- Whether the old terms control should step aside by itself when Legal documents are on (it links to a page, the distance sales contract boxes are added beside it) is a product question, not decided.

Related: checkout-legal-checkboxes.md
