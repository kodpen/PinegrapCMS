---
name: marketplace-tiktok
description: TikTok Shop marketplace (Connections › TikTok Shop, Marketplace Products): its lasting rules, what the base gained, which tiktok-shop-*.md holds what, what registering as a partner asks
module: tiktok_shop
---

## What does TikTok Shop do here?
- A site connects its own custom app on Connections › TikTok Shop (one connection serves every shop of the authorization), adds one marketplace account a shop with its shop and warehouse, pairs product groups with the shop's categories and lists articles, sends stock and price, pulls orders and reports parcels. Built in TT1 to TT5b (PR #12668 to #12912) and bug hunt #12900. No table, no column.
- Markets: the 16 of `pg_tiktok_shop_markets()`; Turkey is not one. Rules shared with eBay, Etsy and Amazon: `marketplace-global-channels.md`.

## Which rules bind it?
- Architect (2026-12-01): the seller's own custom app, as every connected account (`workflow/decisions-made-panel-14.md`).
- Architect (2026-12-01): one account a shop, a market with one currency; its region and cipher sit in the sealed credentials; categories under `tiktok:<region>`.
- Architect (2026-12-01): a price is the base price converted to the shop's currency when sent, as eBay's; no remote picture id is kept, pictures are uploaded with each listing, as Etsy's.
- Architect (2026-12-01): orders by the scheduled pull only; the ORDER_STATUS_CHANGE webhook is not subscribed.
- Architect (2026-12-01): a stored value (a brand id a product, a picture's remote id, a provider id a carrier) is asked of the architect first; none is stored, so no brand is sent.
- Architect (2026-12-02): TikTok's 30 days are the Privacy centre rule "TikTok Shop orders", off by default; a revoked authorization starts nothing (`tiktok-shop-privacy-rule.md`).

## What did the base gain?
- Connect layer: a provider's own authorize page and token request (`authorize_builder`, `token_request`) and `error=auth_denied` (`api/api-connected-accounts-own-endpoints.md`).
- `mp_listing_items()` carries each product's `weight` (pounds) for every provider; `mp_order_email_is_personal()` knows `tiktok.com` as a relay.
- Privacy centre: `pg_privacy_rule_marketplaces()` maps a rule to its provider and Amazon's SQL and bases take the provider, so a further marketplace's rule is a catalogue entry and a map line.
- No connector ability: TikTok uses `category_key`, remote selects, `ships_itself` and `open_statuses`, `data['refused']`, `deferred` and `retry_after`, and the package `notice`.

## Which file holds what?
- App, signed call, shop and warehouse: `tiktok-shop-connection.md`. Categories and pairing: `tiktok-shop-categories.md`.
- Listing and audit: `tiktok-shop-listings.md`; Search Products paging: `tiktok-shop-search-products.md`. Stock and price, pacing: `tiktok-shop-stock-price.md`.
- Orders: `tiktok-shop-orders.md`. Ship Package: `tiktok-shop-shipment.md`. The 30-day rule: `tiktok-shop-privacy-rule.md`.

## What does registering ask of the owner?
- A partner registers in the region of its company papers, with a compliance review of 3 weeks or more; "local partners should choose only their local market". A custom app is reviewed when it is a connector or has 25 sellers or more; up to 10 markets an app.
- Reviews: registration about 5 working days, development 7 to 10, App Store listing 7 to 10 a market, data security about 2 weeks. No fee is named. Development shops test without KYC. API version 1 ended 31 December 2025.
- Docs: `partner.tiktokshop.com/docv2/page/<name>`, drawn by JavaScript: read in a browser.

## What is not verified?
- Nothing was tried against TikTok Shop; fixtures in `tests/fixtures/tiktok_shop/` follow its pages, each tiktok-shop-*.md lists its open points, the first try is the owner's.
- Whether a company in Turkey may register as a partner for other markets shows only when the owner registers. A renewed authorization's refresh token life is not said.
- Not read: four guides on `bytedance.us.larkoffice.com`, `partner.us.tiktokshop.com`, test-your-app, fulfillment-api-overview.
