---
name: trendyol-hunt
description: Bug hunt of the Trendyol connector (PR #15313): what read clean, so the next hunt skips it; Hepsiburada is not built yet
---

## What did the hunt find?
- No fault in the parts below; the PR's fix is in cart quotes (`cart-quotes-hunt.md`). Hepsiburada has no connector yet (plan `marketplace-trendyol-hepsiburada.md`, blocked on API facts), so it was not hunted.

## What read clean?
- Order pull (`mp_trendyol_pull_orders()`): window `max(cursor − 300 s, now − 14 days + 1 h)`, 20-page pass, the 50-page ceiling counted on new entries, cursor from every entry read, `complete` false when the ceiling cannot pass the start.
- Package mapping (`mp_trendyol_package()`): Awaiting/Verified skipped, unit `lineGrossAmount`, seller discount summed per unit with the `lineSellerDiscount` × quantity fallback, Trendyol's own discounts left out, `mp_trendyol_minor()` with `round()`, the stage map (UnPacked and UnSupplied cancelled, UnDelivered and Returned shipped), address city/district order.
- Status push: Picking with the package's lines and quantities, ids held to 1–18 digits, `params` sent as `{}`; own-carrier shipping takes only an http(s) tracking page.
- Stock and price body: barcode rules, a second product under one barcode left out, quantity only for tracked products and capped at 20,000, price refused at 0, TRY-only prices, the 15-minute repeat refusal retried.
- Listing update body, VAT rate snapped to 0/1/10/20 (`tax_rate` NULL = default, `0.000` zero-rated), credentials and seller id checks, webhook registration (https, refused words), finance rows (absolute commission, sign by type), buybox rows.
- `php tools/test.php trendyol`: 223 passed.

Related: docs/memory/commerce/trendyol-orders.md, docs/memory/commerce/trendyol-stock-price.md, docs/memory/commerce/marketplace-repricer-hunt.md
