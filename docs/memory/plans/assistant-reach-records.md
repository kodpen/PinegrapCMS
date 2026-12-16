---
name: assistant-reach-records
description: Plan assistant-reach, steps AR5-AR7, written from census AR2: a product's pictures, options and prices, a page's address, folder and search engine fields, an order marked as shipped
---

## What do the three steps share?
- The census: `workspace/assistant-reach-census.md` and its four files name the function that saves each part. Read the record's file first.
- A field or an action joins its kind in `ws_change_types()`; nothing gets a route or a card of its own. The card draws it as it draws a field today; a list (pictures, options) is a row "Pictures: 3 → 5" with the names under Compare.
- Written by the function the screen or the external API's update already calls for that part, with what the screen's save does after it (history, events, the SEO mark, the audit line). Where the code is inline in the screen, the step moves it into a function both call; the screen's save does not change what it writes.
- Every new field and action is classed in `ws_change_tier()` and holds in `tests/workspace_change_limits_test.php`; tests red first. No table, no column.

## AR5: what of a product?
- Pictures: the whole list in order, the first the main picture, each a file of the file manager the person may pick; written as the API's product update writes them (`api_products_images()`).
- Options: the product's option per attribute, as the API's `attributes` (`api_products_create_attributes()`); a member of a variant set keeps the set's hold (`commerce/variant-set-member-api-hold.md`).
- Compare-at price where `pg_compare_at_price_ready()`; prices by market (`pg_market_prices_save_posted()`'s rules); the address, cleaned as the screen cleans it.
- Not taken: bundle, stock by location, shipping zones, the order form, subscription, gift card, customs, the feed and Merchant Center switches.
- Tier: pictures, options and the address 2; every price 3, as a money field is.

## AR6: what of a page?
- Address: cleaned by `pg_page_form_clean_name()`; the old address is always kept as a redirect (`pg_short_link_page_renamed()`), the person is not asked.
- Folder: by the rule of the API's page update: access is kept or narrowed, never widened (`api/api-folder-access-widening.md`). The card says under the row who can open the page after the move.
- Search engines: nofollow, canonical address, noarchive, the snippet's length.
- Page style and mobile style, checked by `pg_page_form_style_errors()`.
- Not taken: page type and its properties, layout type, home page, the comment texts and mails. A draft, a binned page and a custom form with submitted forms keep the screen's rules.
- Tier: address and folder 3 (visitors' links and who may open it); the rest 2.

## AR7: what of an order?
- One action, `ship`: Mark as shipped for one shipping address, with its tracking numbers, a carrier for each and the ship date, through what the button calls (`pg_order_ship_mark_request()`, `update_order()`).
- It mails the customer where the shop does on shipping, so it is tier 3: always asked, with the line "The customer is told by e-mail." where that mail is on.
- Not taken, each a question for the owner if it is wanted: a refund, store credit, Mark as paid, deleting an order, the ERP's and Paraşüt's documents.

## Screen check?
- Each step: a proposal of its new parts in the panel's talk, Compare, applied, the record's own screen showing the change; a refused one with its sentence; dark and light, 360 px.

Related: docs/memory/plans/assistant-reach.md, docs/memory/workspace/workspace-change-proposals.md
