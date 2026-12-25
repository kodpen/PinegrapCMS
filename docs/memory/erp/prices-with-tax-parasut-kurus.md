---
name: prices-with-tax-parasut-kurus
description: "Prices include tax": an order whose rate total Paraşüt cannot reach goes there a kurus lower while the ERP invoice stays the payment; where the kurus is named, what gives it back
module: parasut
---

## Which orders go to Paraşüt a kurus lower?
- An order placed under the mark (`orders.prices_include_tax`) with a rate whose total no amount reaches with Paraşüt's own VAT: 57.93 at 20% goes as 57.92. At 20% one total in six, at 10% one in eleven. Each such rate of an order gives up its own kurus.
- Before, the driver refused the invoice ("a total Paraşüt cannot reach") and the order screen's Create Invoice too, so one plain order in six had no e-document.
- An order without the mark is refused as before. Its goods always have an amount, and its charges are settled by the checkout or on the invoice (`erp-order-charges-vat.md`); that comes first for an order under the mark too, so only what is left after it is lowered here.

## Where does the kurus come off?
- `erp_edoc_parasut_lowered_lines()` (includes/erp/edoc/parasut.php): off the rate's largest line, as discount, on the lines about to be sent. The invoice's rows are never written.

Related: docs/memory/erp/erp-parasut-invoice-lines.md, docs/memory/erp/prices-with-tax-books.md, docs/memory/erp/erp-order-charges-vat.md
