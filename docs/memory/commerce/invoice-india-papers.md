---
name: invoice-india-papers
description: "A seller in India's ERP invoice: the HS code under a line (gtip), the place of supply by the order's addresses, which papers carry them, why the title does not follow a zero tax's reason yet"
---

## What does the invoice of a seller in India carry beside others'?
- Under a line "HS Code: 0902.10" when its product has one, and "Place of Supply" above the currency. Both on the ERP invoice and its return, not on a purchase, a quote or a purchase order.
- `includes/erp/india_papers.php`; it asks `erp_account_country('') === 'IN'`. For any other seller nothing is written, and the paper is the same to the last byte (test).
- One place serves the panel's PDF, My Account, the public link, the mail's attachment and the archive: `erp_invoice_document_data()`. The order's receipt, its mails and the printed order summary are no invoices and carry neither.
- A template the shop saved itself needs `{{invoice.place_of_supply}}` and `{{hs_code}}` added by hand; both stand in the Placeholder Reference.

## Where does the HS code come from?
- The product's `hs_code` is copied to the line's `gtip` when the line is written: an order's invoice, a typed draft and, for a draft without one, its issue. A return takes the sold line's. So a paper drawn again says what it said then.
- A line written before that has no code and prints none.

## Which place is the place of supply?
- The addresses the tax was taken at: the recipient's state, the billing one for a line that is not sent, the seller's own state for a counter sale. Several recipients: each state once. Outside India: the country's name.
- An invoice without an order: the account's state. No state known: no row.

## Why does the title not say "Bill of Supply" yet?
- A line delivered inside India with a stored rate of 0 may be exempt goods, an address in no tax zone, or a zone at 0: `order_items` keeps the rate and not the reason. A shop that forgot one state's zone would head taxable goods "Bill of Supply".
- An order sold as Tax-Exempt keeps the invoice's title (`plans/named-tax-parts-india.md`).
- `erp_invoice_items.vat_exemption_code` is not used for it: it holds Turkey's three-digit codes.

Tests: `tests/erp_india_papers_test.php`.

Related: docs/memory/commerce/invoice-title-by-country.md, docs/memory/commerce/no-tax-outside-the-tax-area.md, docs/memory/erp/erp-invoice-document-pdf.md
