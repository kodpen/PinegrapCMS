---
name: decisions-made-product-302
description: Decisions made, product part 302 (2026-12-23, owner): a changed tax rate on a recurring ERP invoice and on a subscription renewal; a subscription whose first amount is 0
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-301.md`.

## Which tax rate does a recurring ERP invoice take after the rate changed? (owner, 2026-12-23, agent channel poll 377, message 5728)
- Before: a repeat copied the source invoice's lines with their rate for good; in "issue" mode such invoices took a number with nobody looking.
- Owner (2026-12-23): "Ürünün oranını izlesin". The other choice was to copy always and only warn.
- A line with a product whose rate equals the product's own rate on the day the repeat starts is marked as following the product (the second tax apart). Each new invoice gives a marked line the product's rate of that day; the unit price stays net.
- A rate typed by hand and a line without a product are copied as they are; no path changes a typed rate silently. The invoice does not keep which rate was typed, so nothing else can tell them apart.
- The mark lives in the line inside `erp_invoice_recurrences.form_data`: no column. A product whose rate cannot be read: the stored rate, and `last_error` says so.
- Repeats running before this are not touched. The list warns where a product line is not marked and differs from the product's rate today: "A line's tax rate differs from the product's rate today. To follow it, stop this repeat and repeat an invoice that has today's rate."
- Architect (2026-12-23): stopping and starting the same repeat does not help, as its source invoice still holds the old rate; the sentence names the way that works.

## What does a subscription renewal do when the tax rate changed? (owner, 2026-12-23, agent channel poll 379, message 5730)
- Before: a renewal charged the fixed amount and wrote the first order's rate.
- Owner (2026-12-23): "Yeni oran, önceden haberle". The other choices: the amount stays and the shop bears the difference, or as before.
- `pg_subscription_price_amount()` takes the tax at the product's rate today, with the cart's own function and the first order's tax zone. A changed rate so makes a `price_notice` 14 days ahead, as a changed price does (`commerce/subscriptions-price-notice.md`).
- From the first renewal on or after that date `pg_subscription_renewal_figures()` writes the line at the new rate; until then nothing changes.
- Architect (2026-12-23), an edge the poll did not name: in a shop whose prices include tax the amount does not change, so no notice goes; the split is written at the new rate from the next renewal.
- Subscriptions in a market's currency and legacy profiles are not touched. No schema, no new e-mail.

## What happens when a new subscription's first amount falls to 0? (owner, 2026-12-23, agent channel poll 376, message 5689)
- With renewals run by the shop on iyzico and Stripe no payment means no saved card: the customer got the first term and the subscription never renewed, unknown to both (read in code, not tried). A "first month free" coupon and a gift card do this.
- Owner (2026-12-23): "Ödeme almadan kart kaydı plana girsin": the card is saved without a payment and the subscription opens and renews, as a plan (the path #3310 left for later). A schema addition is asked on its own.
- Built on iyzico and Stripe (`commerce/subscriptions-save-card.md`). Where the method cannot save a card: the order completes; the shop gets one bell, an order log line and a note on the order screen; the receipt page, its plain text and its e-mail tell the customer it will not renew by itself.
- Not chosen: refusing the order.

Related: docs/memory/erp/erp-recurring-documents.md, docs/memory/commerce/subscriptions-decisions.md
