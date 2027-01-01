---
name: january-first-left-untried-hunt
description: Bug hunt (2027-01-01) of the roads the hunts of 1 January 2027 named as not tried or only read: large card sums, days after 2038, cash on delivery, broken letters, the closed page of other designs
---

## What was walked?
- The roads left open by the hunts #24235, #24240, #24233 and #24231, on a sandbox (MariaDB 10.11, PHP 8.6) in Türkiye: Chromium, a stand-in over TLS for Stripe and the text message service at their own names inside the closed network, letters kept by a stand-in for `sendmail`.

## What was fixed? (#24257)
- Excel exports named no column width: dates with a time and amounts from 10,000.00 opened as `###`, the accountant's pack and the ERP reports did from about a hundred million up (`platform/xlsx-writer-cell-text.md`).
- All Commissions and Edit Commission said nothing of an order whose goods were credited on a return invoice without a refund (`order-return-on-account.md`).

## What read clean? (confirmed 1, 2027-01-01)
- By card at the designed checkout: ₺72,000,000.00 and ₺6,754,200,126.42, above the largest order refused in words before any charge; commission of ₺703,562,513.17 to the kuruş; 150 machines given back (₺3,330,000,063.00) at the service, on the return invoice, its PDF and both e-mails.
- 40,000 random sums to 10 billion through the amount functions of Stripe, PayPal, PayTR and iyzico (basket included) and a form's typed fee; 80 orders with a partial refund in the books of Xero and QuickBooks; Paraşüt's sheet of a billion.
- The accountant's pack and seven Excel exports opened: their sums are those of the books. A new year: the number starts again, profit and VAT of the new year hold its own documents, last year's invoice is closed by this year's money.
- After 2038: an exemption certificate to 2041, a booking's times over a clock change in 2039 and 2050, a monthly charge 180 periods on.
- Paid at the door with a code: none, a wrong one, a number changed after it was sent, the right one; the texts go out.
- A deposit at 0 % that a product at 20 % requires, beside goods at 10 %, with and without "Prices include tax": Create Order, the designed checkout, the charge and the invoice agree. The e-mails of a partial refund and of its return invoice.
- With #24233, over HTTP: Trendyol orders, Geliver, Brevo, Postmark and a flow's web address with a cut letter, Windows-1254 and half an emoji (400 before it). Shipment import, short link import (read only, its rows lacked a code), contacts search and both exports, a WordPress import to its end.
- With #24231, in German at 390 px, dark and light, and 1,440 px: the closed page (access ended, membership ended) and My Account of Hello, Bookshop, Boutique, Marketplace and Online Store.

## What reads like a fault and is none?
- A partial refund or credit moves no commission (`order-returns-full-commission.md`). Shipping is filled in on the return form of an unpaid order, to be set to zero.
- The closed page wears the design of the site's home page, whichever page was asked for.

## What was left?
- `payment_callback.php` answers 400 to a Stripe or PayPal message with a byte that is no UTF-8, also with #24233. The services send valid UTF-8; seen with a made-up message only.
- The server's clock itself past 2038: MariaDB 10.11 does not run there. Not tried: İşbaşı's sheet (it asked for a carrier and a whole address first), a real e-document or payment service, a booking series and a work order past 2038, PHP 7.1 beside CI.
- On a phone the refund window breaks a product's name inside a word beside an amount of billions.

Tests: `tests/xlsx_column_width_test.php`, `tests/commission_list_test.php`.

Related: docs/memory/commerce/last-day-untried-hunt.md, docs/memory/commerce/order-largest-total.md
