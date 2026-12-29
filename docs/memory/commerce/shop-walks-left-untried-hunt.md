---
name: shop-walks-left-untried-hunt
description: Hunt (2026-12-28, #22889) of the lines the shop walks of 25 to 28 December left untried or only read: which line of which file was run, how it came out, what was fixed, what is still untried
---

## What was gathered?
- The last sections of the hunt files of `commerce/` and `erp/` that landed since 2026-12-25. Struck out: what a later hunt or fix covered, what a decision settles, what needs a real provider, device or mail program. The rest on a sandbox, money first.

## What was fixed?
- A sales quote with a second tax, invoiced after the shop switched that tax off, gave a smaller draft unsaid (quote-revised-three-times): `erp/erp-tax-names-zones-and-second-tax.md`.
- The bell row of a marketplace order wrote its total as a bare number of cents (printed-to-order): `ui/panel-money-base-currency.md`.
- A flow that writes to who reserved sent the same reminder once per ticket kind (summer-camp): `workspace/workspace-flows-email-record-person.md`.
- A bulk change whose request died counted four of five records and said nothing of the fifth (assistant-product-cards): `workspace/workspace-bulk-step.md`.
- A marketplace line's discount was shared over every line, so a return suggested the wrong amount for a book that cost 16.67; the line keeps its own discount (#22926): `order-line-own-discount.md`.

## What ran clean?
- bridal-shop: two tax rates in one part-paid exchange; a booking deposit refunded whose gift card was spent.
- order-exchange: an exchange in a market's currency, one cancelled after its return invoice, one paid and then cancelled.
- clothing-shop-exchanges, parcel-not-collected, theatre-season: an order paid partly by gift card, shipped in part, exchanged, returned and cancelled: the money owed and the stock.
- product-bundle-life: a set in EUR with an affiliate, returned, cancelled, given as store credit.
- cosmetics-maker: a set's last part at the counter, an order offer beside a one-day sale on a pre-order, a cart quote and a Sales quote with a pre-order. Create Order applies no offer (`offer-repeating-hunt.md`).
- printed-to-order: a marketplace order in EUR to its invoice, the month's report with it.
- visitor-other-currency: quantity prices in EUR with a day's sale and an order offer; a return of four of ten keeps the price paid.

## What was struck out as settled?
- A paid order whose invoice waits for its receipt: `erp/erp-order-paid-invoice-open.md`. The unpaid-transfer job on an exchange: `order-exchange-rest-told.md`. An express order with only saved lines: `cart-saved-line-return.md`.
- curtain-maker's booking widget, its mails and a moved booking: `booking-visitor-hunt.md`, `booking-messages-links-hunt.md`, `booking-move-hunt.md`. The artist's payout: `affiliate-payout-hunt.md`, `consignment-sale-hunt.md`.
- In the code: a place freed by a moved ticket is told to the waiting list (`event_ticket_move.php`); a fee started on the 31st keeps its day (`subscriptions.md`).

## What is still untried?
- Photos from a phone in an enquiry, a request with a signature, the site closed until spring: screens, no money.
- A set in two parcels or on a marketplace; a bulk change of amounts in a second currency; a booking or event ticket priced in EUR; instalments; a trial lesson as an appointment; a cash rounding at the counter.
- What needs a real service: a card's own refund, a renewal's charge, a mail as it is read, a camera at the door.

Related: docs/memory/commerce/untried-shop-work-hunt.md, docs/memory/workflow/bug-hunt.md
