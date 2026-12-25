---
name: erp-home-figures-whole-units
description: The home-currency figures of an ERP document in a foreign currency count in the home currency's smallest unit: total first, VAT per rate, net the rest; which step an older document keeps
module: order_currency
---

## In which unit do the home figures of a foreign document count?
- In the home currency's smallest unit: whole yen, won or Chilean peso; hundredths for every other currency, Kuwaiti dinar included, where every figure is as before to the penny (PR #20293). A document in the home currency is never converted.
- Before, $14.68 at 150.5 was booked as 2,209.34 yen.

## Which figure is rounded, and which is the rest?
- The anchor is the home total: the document's total at its rate, rounded once. Nothing else is rounded towards it.
- VAT, second tax and withholding are rounded once per rate. The net is the total less the taxes; shown per rate, the largest net takes the rest. So net plus VAT is the total in every report.
- Per rate and not per line: Japan's qualified invoice allows one rounding per rate per invoice (architect, 2026-12-24).
- `erp_home_figures()` (`includes/erp/home_figures.php`) is the one place; the VAT report, the accountant's figures and Profit and loss read it. In a home currency with decimals it answers null and each figure is converted on its own.

## What does a document booked in hundredths before keep?
- Its fractions, to its end: `erp_home_value($amount, $rate, $booked)` rounds to the hundredth while a figure in `$booked` has a fraction. Its receipts, returns and store credit follow it, so 47 hundredths are never posted as its exchange difference. Nothing booked is written again.

## Why do an invoice's parts leave no difference of one yen?
- The receipt or return that closes the rest at the invoice's own rate takes what is left of the home total (`erp_home_allocation_read()`). Money put on the account does the same when it brings the currency to zero (`erp_home_on_account()`).
- An invoice whose money all came at its own rate has no exchange difference (`erp_fx_invoice_difference()`).
- Only without decimals: in lira three part receipts can still post 0.01, as before.
- Money booked with a fraction before the change that pays an invoice issued after it: the invoice gets no difference, and the account coming to zero in the currency writes the 0.47 yen left (`fx_diff` / `fx_square`), since it must come to zero. Under one unit the line reads "Remainder of amounts booked in fractions before whole units, …", so nobody looks for a rate (architect, 2026-12-25; `erp_fx_square_text()`).

## Which conversions are not home values?
- A stock cost (`erp_stock_post_invoice()`) and a supplier feed's buy price are unit costs in the home currency and keep their fraction (`erp_to_base()`).
- An order's costs (fee, label, marketplace deduction, product cost) go into the order's currency and take that one's step (`erp_to_step()`).

Tests: `tests/erp_home_figures_test.php`. Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/erp/erp-vat-report-returns-rest.md, docs/memory/commerce/order-part-whole-units.md
