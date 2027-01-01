---
name: building-machines-dealer-hunt
description: Bug hunt (2027-01-01, #24235) of a dealer of building machines: sums of millions to billions, 60 payments, dates after 19 January 2038; what was fixed, read clean and left
---

## What was walked?
- A sandbox in Türkiye, panel in Turkish, lira with euro and dollars, the ERP on: machines of 18 to 66 million, eleven invoices of 180 million, one of 1.2 billion, parts of 0.35, 15 orders up to 8.99 billion.

## What was fixed?
- ERP amount boxes cut a typed billion's last kuruş: `erp/erp-amount-box-width.md`.
- A product's Performance card cut its revenue with an ellipsis: `ui/figure-value-long-amount.md`.
- View Order: "416 × ₺18.000.000,00" broke inside the price at 390 px; a line total of billions ran over its card at 1,440 px.
- A dashboard goal above a billion was refused; now up to a trillion.
- A refused product price names the largest one: `order-largest-total.md`.

## What read clean?
- On screens: an account with an opening balance and a credit limit of billions, a counter sale of 172.8 million with its change, a receipt, a transfer, a till, the quote's page at 390 px.
- By functions, screens read after: quote to invoice, 60 payments that close it to the kuruş, a dollar purchase with its exchange difference, tax at customs, a return of one machine, two cheques. Profit and loss, VAT report, cash flow, Aging and the statement agree with the sums of the documents.
- Eight papers as PDF, chart axes ("250 Mn", "1 Mr"), Order, Tax and Customer Report, `customer_rhythm.avg_order` at its top (no screen reads it).
- Percentages, tax and typed figures on 40,000 random sums up to 10 billion against whole-number arithmetic.
- After 2038: a quote, a cheque and a purchase order, a yearly calendar event 2036 to 2044, a repeating invoice to 2041, a membership's end, a task with a reminder, a plan item; 1968 as a task's start and in the date helpers. Columns are `DATE` or unsigned `INT` (to 2106); `UNIX_TIMESTAMP()` of a later day is NULL on MariaDB 10.11, and its callers compare with today only.

## What was left?
- Bounds refused with words that such a dealer meets: a free shipping band from 42,949,672.95, an offer's amounts from 21,474,836.47, "Smallest order invoiced on its own" above 10 million, a payment notice above 100 million.
- On a Turkish panel an ERP quantity "1.250" is 1.25, as decided (`erp/erp-number-input-and-display.md`); the line's sum shows it.
- Not tried: a payment link, a card payment, the accounting and e-document services with a stand-in (their amount helpers were read only), a commission of a billion, a rental by the month, a work order, a booking series and a certificate after 2038, the accountant's pack, a year's carry-over, Excel itself.

Tests: `tests/building_machines_dealer_hunt_test.php`.

Related: docs/memory/commerce/order-largest-total.md, docs/memory/erp/erp-amount-box-width.md, docs/memory/data/cut-value-hunt.md
