---
name: winery-hunt
description: Bug hunt of a small winery (2026-12-29): bottling, bottle and case, excise beside VAT, age limit, tasting day, restaurants on account, a customer abroad, the club; what was fixed, read clean and left
---

## Which story does the hunt walk?
- A winery with a shop, a tasting room and restaurants as customers, made-up data, sandbox with the ERP, screens at 1440 and 390 px. Each feature was hunted alone before; this walk takes the seams between them.

## What was fixed? (PR #23215)
- A deposit crate with "Taxable" off took the zone's rate on a typed invoice, quote or purchase, though the shop sold it untaxed: `erp_product_line_rate()` now starts it at 0% (`docs/memory/erp/erp-recurring-invoice-tax-rate.md`).
- An order paid by gift card and given back as store credit never asked for its return invoice, so the account went on owing: `erp_order_flow_refunded()` counts the `return_gift_card` rows too (`docs/memory/erp/erp-return-store-credit.md`).
- A quarterly repeating invoice was proposed one month ahead: the date follows the chosen period (`docs/memory/erp/erp-recurring-invoice-day.md`).

## What read clean?
- Bottling: tank, empties, corks and labels go out, bottles come in at their cost; a make undone after sales gives the goods back and the bottle count stops at 0; Stock Planning leaves the undone make out.
- Bottle and case of six: price per litre in list, page, cart and both feeds; one stock; one bottle returned out of a case.
- Excise beside VAT: web order, counter sale, invoice, part return, a rate changed within the month; the VAT report's names.
- Age and members: a members' page and its product stay out of search, sitemap, feeds and breadcrumbs, and the product answers "not found"; the required age box is asked in cart and express order.
- Tasting day: ten places at three hours, two friends in one order, one drops out, the day moved, bottles at the counter on the same account.
- Restaurants: group price, quote to order to invoice, one receipt over several invoices, crates given back, the credit limit at the checkout.
- Abroad: EUR market with a fixed price, shipping by weight and zone, invoice, cancellation and return invoice, a USD gift card spent on a EUR order and part of it given back.
- Club: six bottles a quarter bought offline; the period in cart, receipt and order; stock from the bottles; the typed invoice that repeats every three months.

## What was left, and why?
- VAT report, Summary: "Liquor tax on sales" is the ERP's own second tax only. A shop that also names a zone tax "Liquor tax" finds the whole of it under "By tax name" (`docs/memory/erp/erp-vat-report-by-name.md`).
- The classic product page shows a subscription's price without its period; the classic cart, checkout and receipt name it (`docs/memory/commerce/subscriptions-said-before-buying.md`).
- A subscription paid offline makes no renewal and no row under Subscriptions: the shop collects each payment by hand (`docs/memory/commerce/subscriptions-no-renewal-after-charge.md`).

## What was not tried?
- A renewal charged by a payment service, mail as it arrives, a refund through a payment service.

Related: docs/memory/commerce/wine-shop-hunt.md, docs/memory/commerce/vineyard-hunt.md
