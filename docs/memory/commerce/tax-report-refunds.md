---
name: tax-report-refunds
description: Which refunds the Tax Report takes off and on which day: a refund by lines or by money, a refund of 0 on an unpaid order, a payment voided or marked refunded, why a return invoice is not read
module: tax_report
---

## In which period does a refund stand?
- On its own day (`order_refunds.created_at`), also when the order is from an earlier period.
- A row of amount 0 counts when it is a refund by lines of units nobody has paid for (a "Collect later" counter sale, `counter-sale-refund-by-lines.md`): it takes the tax of the lines it names, on its own day, never more than is left. Architect (2027-01-01), #24052. Before, 32.00 stayed "Tax left" where the VAT report said 28.00.
- Any other row of 0 counts nothing: the points record of a cancellation (`refund_type` `points`), one that names no units. It does not bring a cancelled order that was never paid back into the report either.
- A return invoice is not read: goods credited by it alone are in the VAT report, and the page says so. Architect (2027-01-01): reading both could take the same goods off twice, in two months.
- Ways back with no `order_refunds` row: goods exchanged (tax-report-exchanges.md), a payment voided at the cancellation, "Mark refund as processed", and gift card money given back by hand. The void and the mark set `orders.refunded_at`: what the rows do not hold counts on that day, or on the order's own day where the mark has no day (older data), so the order nets to 0 there and is still seen. Known limit: the gift card has no day and shows nowhere; the page says so.
- A refund that names lines (a return, or the lines chosen on the order's page) takes the tax of those lines, for orders with and without names; any other takes it by money back / paid, never more than is left under a name.

Tests: `tests/tax_report_test.php`. Related: docs/memory/commerce/tax-report-orders.md, docs/memory/commerce/tax-report-exchanges.md, docs/memory/commerce/counter-sale-refund-by-lines.md, docs/memory/commerce/refund-came-back.md
