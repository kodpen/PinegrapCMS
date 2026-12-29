---
name: untried-shop-work-hunt
description: Hunt (2026-12-28, #22680) of what the shop PRs of 2026.11.0 said they had not tried: what was tried and is right, the two faults fixed, and what only a real provider key or the tester can try
---

## What was gathered?
- The "not verified" lines of the PRs merged since 2026-12-14: 3,647 on shop and money. 804 need a real provider or device, 880 more no shop trial (versions, looks, memory). Of the other 1,963 the 345 most harmful were read, and scenarios drawn from them tried, not every line.
- One sandbox: PHP 8.6, MariaDB 10.11, ERP on, dollar base, markets in euro and yen, a local stand-in for Stripe.

## What was fixed?
- A return of pieces the order screen's refund by lines had paid back already suggested the same money again, with "Refund through" the service chosen (83.35 twice). `pg_return_units_open()` leaves out units that can be no other pieces of the line; the plan's `went` holds their worth. The card says so and opens on 0. `refund_suggested` in the API follows, and such a return pays for no exchange order.
- A renewal's order keeps no card type or number (`subscriptions-renewal-keeps.md`), yet its receipts, View Order and Print Order drew both labels empty. An empty value has no row now; the buyer's order page says "Paid with" for Klarna and the like, as the receipt did.

## What is right?
- Orders in USD, EUR and JPY, tax on top and tax in the price, offer, gift card, exempt buyer, three recipients, the classic pages with Order Preview: checkout, receipt, order, invoice and till agree.
- Refund by lines with the ERP on, mixed with returns, store credit and cancels, over random orders: never more than was paid.
- A payment approved at the bank: the buyer never back, the webhook first, twice, or after the return.
- Subscriptions: first order, renewal, tax in the price, exempt, declined and paid at the next try, commission.
- Booking deposit by card, its refund and the cancelled booking. Cart quote to order. Affiliate commission taken back.
- API: service refund, a repeated call, a return from start to refund, a counter sale paid in two parts, in part returned.
- Order Report, tax report, VAT report and the Excel export against sums over the orders. A foreign cheque that bounces and is paid later at another rate.

## What reads like a fault and is none?
- Two recipients pay a cent less shipping than one: each is rounded. Order Report's subtotal is less than the orders' when prices hold the tax: the tax is taken out.
- Credit for EUR 281.59 came to 321.26: base amounts are rounded up.

## What can only a real key or the tester try?
- Payments, refunds and disputes with live Stripe, PayPal, PayTR and iyzico keys, Apple Pay and Google Pay.
- Carriers' labels, live rates and tracking; marketplaces; Xero, QuickBooks, Paraşüt, İşbaşı; e-document providers; VIES.
- Mail, SMS and WhatsApp arriving, mail in real mail programs.
- Safari, Firefox, phones, screen readers, printers, barcode scanners, card terminals.
- MySQL 5.7 and 8, PHP 7.1, IIS, and dev with its real data.

## What was left?
- A shop whose base currency has no decimals, a form fee by card, a bundle in a refund by lines, an exchange in euro, stock locations, a back-dated till outflow, foreign deposits, mails in a second language.

Tests: `tests/return_units_refunded_by_lines_test.php`, `tests/order_card_rows_test.php`.
