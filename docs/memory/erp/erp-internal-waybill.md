---
name: erp-internal-waybill
description: Internal ERP waybill (irsaliye; no driver sends e-Irsaliye): files, series, one open waybill per address of an order, derived invoiced state, editor reuse, units and templates.
---

## Which files and tables make up the internal waybill?
- `includes/erp/waybills.php` (logic), `includes/erp/waybill_form.php` (form), `includes/erp/templates/waybill_default.html`; screens `erp_waybills.php`, `add_erp_waybill.php`, `edit_erp_waybill.php`, `get_erp_waybill_pdf.php`. Tables `erp_waybills` / `erp_waybill_items`.
- It is no e-İrsaliye. `erp_waybills.edoc_provider` / `edoc_external_id` exist since the driver layer and the driver contract names `send_waybill` (`erp_edoc_waybill_send()`, the order card's e-Delivery Note step), but no driver implements it: the Paraşüt API has no call that turns `shipment_documents` into an e-İrsaliye (plans/erp-edocument-leftovers.md).

## How are series and numbers handled?
- `erp_waybill_series()`: constant `ERP_WAYBILL_SERIES` (optional, `config.php`), else invoice series + `S` (PGF → PGFS). No `config` column (docs/memory/data/config-table-no-varchar.md).
- Number `erp_next_number($series, 'waybill', $year)` at save time, inside the transaction; the document is born `issued`, there is no draft stage.

## What are the order and invoice links?
- One open waybill per shipping address of an order (`erp-waybill-per-address.md`). An order none of whose lines has an address (counter sale, shipping off, brought in without one) takes one, `ship_to_id` 0, with all its lines but donations and the account's address.
- Fill from an order, `erp_waybill_data_from_order()`: `ship_tos` keeps district in `city` and province in `state`; the mapping is the same as `erp_account_for_contact()`, inverted. Carrier/ship date from `erp_order_shipment()`.
- Several recipients: a line without an address is on no note.
- Invoiced state is derived, no column: `erp_waybill_invoice_state()` reads a LEFT JOIN on `erp_invoices` (missing/`cancelled` → `none`, `draft` → `draft`, else `invoiced`). `erp_invoice_draft_delete()` drops the link via `erp_waybill_unlink_invoice()` (guarded by `function_exists`).
- Where the invoice opens: `erp_waybill_invoice_url()` ('' for `none`, the draft editor for `draft`, `edit_erp_invoice.php` otherwise). The drawer (`erp_drawer_waybill()`) uses it; it used to link a cancelled invoice the list and full page hide (#4368).
- Order-linked waybill → `erp_invoice_for_order()` / `erp_invoice_from_order()`; manual waybill → draft via `erp_invoice_draft_save()`, each line priced and rated by `erp_product_for_line($product, account)` as the editor and `POST /erp/invoices` do: the product's own rate, else the account's zone rate. Before PR #1131 (#1068) a product left to the zone (`tax_rate` NULL) got 0% and the issued invoice carried no VAT.
- The invoice takes the note's ship date and carrier where it has none (`erp_waybill_write_back()`): an order-linked note right after the link (#4433, PR #4516); a manual note's draft inside `erp_invoice_issue()` before commit, which returns `written_back` for the draft screen's notice (#4695).
- A draft opened from a note keeps the note's account: `erp_waybill_account_refusal()` in `erp_invoice_draft_save()`, `erp_invoice_issue()` and the API's draft checks. Before, a changed account tied the note to another account's invoice (#4695).
- An invoiced note is not cancelled (erp-waybill-save-checks); cancel keeps the number.

## How do the editor and document work?
- Item rows reuse the invoice editor's `data-erp-*` markup and `erp_invoice_editor.js` as-is (no price column). Unit codes: one list, `erp_waybill_unit_codes()` (erp-waybill-save-checks).
- Template: `config.erp_waybill_template` saved on the ERP settings screen (4.60, `erp_waybill_template()`), else the built-in file (erp-document-templates-settings).
- `data-confirm-content` is a native `confirm()`, not a modal.

Related: docs/memory/erp/erp-waybill-save-checks.md, docs/memory/erp/erp-local-sale.md, docs/memory/erp/erp-document-numbering.md
