---
name: checkout-terms-checkbox
description: When submit_order.php asks for the terms checkbox (terms, agree_terms): a page with a Terms Page that drew it; the express order leaves its own terms row out while Legal documents are on
module: legal_documents, widgets_cart
---

## When is the terms checkbox required?
- `submit_order.php` asks for the terms ("Agreement to the terms and conditions is required.", marked on `terms`) when `pg_checkout_terms_required()` says so: the express order or order preview page has a **Terms Page** and was not last drawn without the control.
- Either box agrees (`pg_checkout_terms_agreed()`): the classic `terms` or the designer express order widget's `agree_terms`. Before PR #17383 only `terms` counted, so a designer checkout with a Terms Page refused every order.
- Nothing recorded for the page (an old session, a post no draw preceded) still asks for it.
- Before PR #14894 (issue #14889) a Terms Page alone was enough, so a classic Order Preview whose layout dropped the control refused every order.

## How does the server know the control was drawn?
- `pg_checkout_terms_note($page_id, $html)` keeps `$_SESSION['ecommerce']['terms_drawn'][page_id]` = `pg_checkout_terms_drawn($html)` (an `<input>` named exactly `terms` or `agree_terms`).
- Called by the classic express order and order preview (`get_page_content.php`, before `pg_legal_documents_inject()`), the designer order preview widget (`_render_system_widget_order_preview()`, after `$form->prepare()`; the widget drops `terms` when `has_terms` is false) and the designer express order widget (both its paths, `widgets_cart.php`).
- Only a draw with a `submit_purchase_now` button is kept: an empty cart leaves the last record.
- The record is in the session, not a posted marker like `opt_in_displayed`, so removing a field from the form cannot skip a drawn control.

## When does the designer express order leave its own terms row out?
- Owner (2026-12-24, poll 421): "Belgeler açıkken kalksın". While **Legal documents** are on, the express order draws no terms row of its own (`agree_terms` and its link to the starter's "Order Terms" text): the pre-information form and the distance sales contract are the terms. Before, a buyer of a new Turkish shop ticked three required boxes, the third for a text nobody at the shop had written.
- A page with a **Terms Page** keeps its box and its rule; with the documents off every page draws the row. `pg_eo_draws_terms_row()` decides, and reads the Terms Page as `submit_order.php` does (`pg_order_checkout_page_sql()`).
- The saved tree is never written: `pg_eo_leave_out_terms_row()` takes the row out of the copy being drawn, and `pg_checkout_terms_note()` then records a draw without the box. On the designer's canvas the row stays, so it can be edited for the day the documents are off.
- What goes: the box, the label around it or naming it, and a block left empty by that (`_pg_member_drop_control()`). The `eo_terms` section draws nothing and the `has_terms` flag is false.
- The hidden "Order Terms" window of the tree stays in the page: a link the shop placed itself still opens it, and its "I Have Read and Accept" button only closes it when there is no box.
- The classic pages and the order preview widget draw their `terms` box only with a Terms Page, so nothing changes there.

Related: checkout-legal-checkboxes.md
