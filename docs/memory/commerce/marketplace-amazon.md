---
name: marketplace-amazon
description: Amazon marketplace (Connections › Amazon, Marketplace Products): its lasting rules, what the base gained for the next marketplace, which amazon-*.md holds what, what registering asks
module: amazon
---

## What does Amazon do here?
- A site pastes its private application's refresh token on Connections › Amazon (one connection a region), adds one marketplace account a country, pairs product groups with product types, offers articles on catalogue products or creates the ones the catalogue lacks, sends stock and price through the queue, reads seller-shipped orders on the schedule and confirms parcels. Built in AZ1 to AZ7 (PR #12586 the last). No table, no column.

## Which rules bind it?
- Architect (2026-11-28): the seller's own private application, authorized in Seller Central, no consent page (`workflow/decisions-made-panel-14.md`); a Kodpen application in Amazon's store would be the broker put off on 2026-11-21.
- Architect (2026-11-28): one account a marketplace, a country; types and attributes under `amazon:<marketplace id>`; a price is the base price converted when sent, as eBay's.
- Architect (2026-11-28): offers on catalogue products first, then new products; no bulk feed.
- Architect (2026-11-28): no orders Amazon ships itself (FBA), by the reason of the n11 warehouse decision (`workflow/decisions-made-marketplace.md`); stock is sent only for what the seller ships. The owner was told and may decide otherwise.
- Orders only by the scheduled pull (notices need AWS); without the buyer roles an order comes in with no address and its `notice`.
- Architect (2026-11-28, 2026-12-01): Amazon's 30 days are the Privacy centre rule "Amazon orders", off by default (`amazon-privacy-rule.md`). n11, Trendyol, eBay, Etsy and Merchant Center work as before.

## What did the base gain?
- Connect layer: a provider may say `'connect_by' => 'refresh_token'`; its drawer shows a Refresh token field (`connections_paste_form()`), `pg_connect_paste()` tries the token at once and names the account by the provider's `paste_identity`, and `pg_connect_save_account()` is shared with the redirect path (`api/api-connected-accounts-pasted.md`).
- Privacy centre: a rule's dry run may answer `bases`, shown as effect lines on the Retention rules card (`pg_privacy_centre_dry_run_effects()`); a rule may be bound to a marketplace's orders through `marketplace_order_map`.
- The marketplace connector base gained no ability: Amazon uses eBay's `category_key`, remote selects, verdicts in `data['results']`, `ships_itself` and `open_statuses`, and Etsy's package `notice`.

## Which file holds what?
- Paste, regions, fields, the test: `amazon-connection.md`. Product types and pairing: `amazon-product-types.md`.
- Offers by barcode: `amazon-offers.md`. New products: `amazon-new-products.md`. Stock, price, pacing: `amazon-stock-price.md`.
- Orders and shipment: `amazon-orders.md`. The 30-day rule: `amazon-privacy-rule.md`.

## What does registering ask of the owner?
- A private developer profile for the company's own selling account, reviewed in one to two weeks; the roles named in the setup lines; the client secret rotated every 180 days. Buyer addresses need further roles Amazon checks.
- Data Protection Policy: buyer data 30 days after delivery at most, encrypted, a leak told in 24 hours; from 25 August 2026 a firewall and sealed credentials (`waf/`). No API fee: the yearly fee announced in 2025 was dropped. The sandbox gives fixed answers only.
- Docs: `developer-docs.amazon/sp-api/` (`docs/`, `reference/`, `changelog/`).

## What is not verified?
- Nothing was tried against Amazon; fixtures in `tests/fixtures/amazon/` follow its documentation, each amazon-*.md lists its open points, the first try is the owner's.
- Left open by Amazon's pages: whether a private application is authorized again every 365 days, whether it may have the address roles, whether a Professional selling account is needed.
- Shipment uses Orders v0 `confirmShipment` (v2026-01-01 has none yet); v0 `getOrders`, unused, ends 27 March 2027.
