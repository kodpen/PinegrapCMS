---
name: erp-fine-unit-price-services
description: A line priced finer than a hundredth (0.085) at Paraşüt, İşbaşı, Xero, QuickBooks and in the ERP Export files, and on an incoming e-invoice: who takes the decimals, when it goes as one piece
---

## What is each service sent for 8,430 words at 0.085 (716.55)?
- Xero: quantity 8430 at 0.085, with `?unitdp=4` on the request; one that goes as one piece is on an item of its own (`api/xero-one-piece-item.md`).
- Paraşüt, İşbaşı, QuickBooks and the ERP Export sheet for Paraşüt: one piece at 716.55, "Translation (8,430 × 0.085)"; the unit is named beside the quantity unless it is the piece. Never a discount nobody gave: before, 0.09 with 42.15 off, which the buyer's e-document would show.
- A discount somebody gave stays a discount (at QuickBooks and on a Xero credit note, which take none on a line, the piece goes at what is left).
- A price whose rounded figure comes to the same total with the quantity (1 × 0.085) goes rounded, in its own quantity.
- The ERP Export invoices CSV writes the exact price (0.085) beside the line total.

## Which code does it?
- `erp_line_at_its_price()` (`includes/erp/order_bridge.php`) makes the one piece and leaves its figures in `one_piece`; `erp_line_pieces_text()` writes them, `erp_line_sent_text()` puts them behind the name, cutting the name and never the figures.
- Xero's own rule is in `pg_accounting_sync_xero_line()`: one piece too where the price has more than four decimals, the total is not price × quantity (whole yen), or the product ends in half a hundredth (Xero does not say which way it rounds).
- A line without a fine price goes as before, an order's "prices include tax" line included (`prices-with-tax-books.md`).

## Which documentation says so? (read 2026-12-26; nothing tried live)
- Xero: developer.xero.com, guide "Rounding in Xero" (two decimals by default, four with `unitdp=4`, `LineAmount` and totals stay at two; read as search excerpts) and the `unitdp` parameter of `createInvoices` and `createCreditNotes` in XeroAPI/Xero-OpenAPI `xero_accounting.yaml`.
- QuickBooks: Intuit's reference calls `UnitPrice` a decimal and names no number of decimals: one piece.
- Paraşüt (apidocs.parasut.com) and İşbaşı (developers.isbasi.com) answer 403 to a cloud session: not read, so one piece. Whoever reads there that a line's price takes four decimals may send the exact price.

## What does one piece cost?
- At Paraşüt such a line goes on a card of its own that tracks no stock (`erp-parasut-one-piece-card.md`): the goods are taken out of the product's card there by hand.
- İşbaşı keeps a card's unit and stock by item code, so such a line goes on a card of its own, `PG-<id>-SUM`; the product's own card is not touched.
- QuickBooks: such a line goes on a second item of the product that tracks no stock (`api/quickbooks-one-piece-item.md`), and so it does at Xero (`api/xero-one-piece-item.md`).

## What does an incoming e-invoice keep?
- A price of up to four decimals as it stands (0.085 × 8,430), when it comes to the document's own line total; it used to be folded into one unit.
- One with more decimals (0.012345), or a total its price does not come to, is one unit of the document's amount with the quantity and price in the text. The limit is four decimals: the price box takes no more, and a draft must be able to be saved.

## What if hundredths come back over a stored line?
- No accounting service sends lines back today. The rule is in `erp_price_exact()`: 9 over a stored 0.085 keeps 0.085, 10 is 0.10 and clears the fine price.

Tests: `tests/erp_fine_price_services_test.php`.

Related: docs/memory/erp/erp-fine-unit-price-lines.md, docs/memory/erp/erp-parasut-invoice-lines.md, docs/memory/erp/erp-parasut-one-piece-card.md, docs/memory/erp/erp-isbasi-product-card.md, docs/memory/api/xero-sync-driver.md
