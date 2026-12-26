---
name: erasure-order-texts
description: A personal data erasure and an order's cancellation reason, PO number, return and refund notes, EU VAT number (mark, readers, copies) and the watchers of order lines [decision]
module: privacy_order_texts, privacy_vat_ids
---

## Which texts of an order are emptied?
- Architect (2026-12-25): the order's notes, `cancellation_reason` (also what staff typed), `po_number`, `order_returns.customer_note` and `decision_note`, `order_refunds.notes`. The decision, its fixed reason, the amounts and the days stay.
- One reason stays: the unpaid-transfer sweep's own sentence, told by the sweep's own comparison (`pg_transfer_cancel_reason_patterns()`). No form offers fixed reasons, so nothing else can be told apart.
- The retention rules for orders and carts empty the reason and the PO number too (`orders` entry). A kept sentence is no work left (`pg_privacy_reason_goes()`), or its order would be taken every night. `order_refunds` is in no order rule.

## What happens to the EU VAT number of an order?
- Architect (2026-12-25): it goes in every case, no exception for the reverse charge. `orders.vat_id` becomes the mark `PG_VAT_ID_ERASED`, `vat_request_id` is emptied; `vat_checked_at`, the tax figures and the reverse charge stay (`pg_vat_order_tax_mode()` reads a filled `vat_id`).
- Its copies go too: the checks of a subscription (`subscription_events`, kind `vat_check`: the mark, the times stay, the reference goes) and the exact number in the notes of the invoices of the person's accounts, where "(erased)" stands in the note's language. A kept PDF is not touched.
- An entry of its own that no retention rule runs: a shop's setting must not remove tax numbers nobody asked about.
- Before it runs, the erase screen and the Answer tab name the orders sold under the reverse charge without a kept invoice document (`pg_privacy_vat_unshown_html()`), so that the invoice can be drawn first.
- No requester id is sent to VIES today (`commerce/eu-vat-checkout.md`), so `vat_request_id` is empty anyway.
- The VIES answer is kept in a cache file for a day and goes by itself.

## Who reads the mark?
- `pg_vat_id_erased()` says it; every reader of `vat_id` asks it. View Order and the printed order say "Erased" and keep the note with the day; the API gives `vat_id` null and `reverse_charge` true.
- It is never sent to VIES, not offered for a renewal's check and not copied to a new order. An erased person's subscriptions are ended, so no renewal runs.

## What about the watcher of an order line?
- `order_items.add_watcher` (a user name or address from a link) is emptied where it is one of the person's, on anybody's line. No index serves it: the table is walked by id.

## In which order do the VAT ids go?
- `invoice_vat_notes` before `order_vat_ids` and `subscription_vat_checks`, which carry `'last' => 1`: the notes are searched by the numbers those two hold (docs/memory/core/privacy-erasure-can-be-finished.md).

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/erasure-sent-copies.md, docs/memory/commerce/eu-vat-checkout.md
