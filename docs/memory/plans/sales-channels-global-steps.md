---
name: sales-channels-global-steps
description: Plan part (architect 2026-12-01): TikTok Shop's steps TT1 to TT6 and what was settled for them, no table and no column; claim as [plan:sales-channels-global] <step>
---

## What was settled? (architect 2026-12-01, not the owner's words)
- The seller's own custom application at TikTok Shop, as every connected account (`workflow/decisions-made-panel-14.md`).
- One marketplace account a shop: a shop is one market with one currency, and its `cipher` and region sit in the sealed credentials. One connection serves every shop of its authorization. Categories under `category_key`, `tiktok:<region>`.
- A price is the base price converted to the shop's currency when sent, as eBay's. No remote picture id is kept: pictures are uploaded with each listing, as Etsy's.
- Orders by the scheduled pull only; the ORDER_STATUS_CHANGE webhook is not subscribed.
- Facts and their pages: `plans/sales-channels-global-census-tiktok.md`, open points `-census-unread.md`. What the base has: `commerce/marketplace-ebay.md`, `-etsy.md`, `-amazon.md`.

## Which steps? (M about 1,000 product lines, S under 400; each waits for the one before it)
- TT1 (M) TikTok Shop connected.
  - Provider `includes/connect/providers/tiktok_shop.php`: app key and secret, the seller sent to TikTok's authorize page, the code changed at TikTok's own token address, the 7-day access token renewed.
  - Connector `connectors/tiktok_shop.php` with `test_credentials` and the signed call (HMAC-SHA256, timestamp): the shop as a remote select from Get Authorized Shops, the warehouse as a remote select. Named on Connections.
  - Its setup lines: registering as a partner, the custom application, the reviews and how long they take, the markets (Turkey is not one).
  - The Marketplace settings' search words also name eBay, Etsy and Amazon, which they lack (`includes/settings/registry.php`).
- TT2 (S) Categories and pairing: the shop's leaf categories and a category's attributes into the cache; a product group paired on the screens the other marketplaces use.
- TT3 (M) Listing: pictures uploaded as files, then the product with its SKUs, sales attributes, stock at the account's warehouse, price in the shop's currency and package weight. No picture, no weight or no paired category is refused before any call. TikTok audits every product: its state and refusal reasons are read back as listing status.
- TT4 (S) Stock and price through the queue: one product a call, paced by the limits the answers carry.
- TT5 (M) Orders and shipment: orders changed since the last read, their details 50 a call, into `mp_import_order()` in the order's currency; an order still UNPAID or ON_HOLD waits for the next read. A parcel reported by Ship Package with the tracking number and TikTok's shipping provider matched from the parcel's carrier; without a match the parcel is refused with the reason.
- TT6 (S) Close-out of the whole plan: `commerce/marketplace-tiktok.md` and what the base gained; this file, `plans/sales-channels-global.md` and every `sales-channels-global-census*.md` deleted, what lasts of them moved to `commerce/`; the architect told.

## What does every step keep?
- What `plans/sales-channels-global.md` says under "What does every step keep?": a base change is an ability a connector may leave out, fixtures from TikTok's documentation (a step reads its own pages again, in a browser), no table and no column, screens in the look.
- A step that finds it needs a stored value (a brand id a product, a picture's remote id, a provider id a carrier) stops and asks the architect.
- TT5 reads TikTok's data rules for buyers' data again; a keep limit is a Privacy centre rule as Amazon's (`commerce/amazon-privacy-rule.md`) and is asked of the architect before it is built.

## What is not known?
- Nothing was tried against TikTok Shop. Whether a company in Turkey may register as a partner for other markets shows only when the owner registers. The first try is the owner's.
