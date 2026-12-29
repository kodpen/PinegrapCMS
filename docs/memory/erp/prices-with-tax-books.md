---
name: prices-with-tax-books
description: "Prices include tax" in the books: the ERP invoice of an order, its returns and refunds, profit, reports and exports take a line without its tax by the order's mark; what is owed
module: tax_inside
---

## Which rule do the books follow?
- The order's own mark, `orders.prices_include_tax`, never the setting: an invoice drawn today, or drawn again, for an order placed before the switch reads as that order was charged.

## How is such an order's invoice built?
- `erp_order_lines()` works each line out as it was charged (discount share, tax inside, as the checkout) and then writes it without its tax (`erp_order_line_without_tax()`): line total less discount plus tax is what was paid for the line. The document's discount is the given one less the tax it held.
- The unit price is the line total divided by the pieces, to the hundredth: 3 x 10.00 at 19% is 8.40, line total 25.21. The line total is the figure that holds.

## What does a product picked on a quote or an invoice bring?
- Its price without the tax it holds: `erp-line-price-follows-shop.md`.

## What does a returned piece give back?
- Its share of what was paid: lines carry `tax_inside` (`erp_returnable_lines()`), and `erp_return_build()` shares the amount with its tax, then takes the tax out. Pieces add up to the line in every figure; the unit price is not used. A refund by lines and a customer return give the same amount.

## Who multiplies the unit price and the pieces?
- Paraşüt and İşbaşı drivers, the old order-screen Paraşüt invoice, the ERP Export sheet for Paraşüt: `erp_line_at_its_price()` sends a price a hundredth or so up and the difference as a discount, so the pieces and the line's amount both hold. Xero and QuickBooks send such a line as one piece at its amount, the pieces in its text.

## What do the reports count?
- Order Report and `GET /reports/sales`: Subtotal and Net sales without tax for either kind of order, so the columns still make Total. A goal on a product group, best sellers and Performance revenue: the line's price less its tax. The One-Stop Shop Report's taxable amount likewise.
- Profit: the sale is total less tax, as before. A marketplace's commission is counted from the price with its tax.
- The orders list's Paraşüt workbook takes the dialog's rate out of such an order's prices, box ticked or not.

## What was looked at and left?
- Reward points are the product's points times the pieces, no amount.
- At one rate Paraşüt reaches only totals B + round(B x rate): such an order goes there a kurus lower, the invoice here stays the payment (`prices-with-tax-parasut-kurus.md`). A finer unit price does not change it.
- A printed invoice shows 3 x 8.40 = 25.21 until unit prices finer than a hundredth (plan `erp-fine-unit-prices`).

## What does an affiliate earn on such an order?
- The commission of the same sale without the mark: `commerce/affiliate-commission-base-currency.md`.

## Tests?
- `tests/prices_with_tax_books_test.php`: ten orders under both rules, returns piece by piece, every report on SQLite.

Related: docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/prices-with-tax-papers.md, docs/memory/erp/erp-discounted-order-vat.md, docs/memory/erp/erp-return-documents.md
