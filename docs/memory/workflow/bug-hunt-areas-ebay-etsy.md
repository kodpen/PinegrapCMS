---
name: bug-hunt-areas-ebay-etsy
description: Bug hunt of the eBay and Etsy marketplace connectors (2026-12-01): what was read, the two faults fixed, issue #12742, the screens opened on a sandbox, what read clean and what was left open
---

## What was read?
- `includes/fn/ebay.php`, `includes/fn/etsy.php`, `connectors/ebay.php`, `connectors/etsy.php` (all whole), `ebay_account_deletion.php`, the eBay and Etsy rows of `mp_providers()`, the token path of `includes/fn/connect.php` (`pg_connect_api()`, `pg_connect_access_token()`, `pg_connect_refresh()`, `pg_connect_token_request()`), the order pull and shipment report of `sync.php`, `mp_order_contact()` in `orders.php`.
- Tests `tests/ebay*_test.php`, `tests/etsy*_test.php`: all passed before the hunt.
- Checked against the Amazon hunt's faults: the rate direction was already fixed (#12712); no eBay or Etsy list read stops at its first page where more matter; a token eBay or Etsy calls expired comes back as 401, which `pg_connect_api()` renews once.

## What was fixed?
- eBay account deletion notices never found a buyer: `pg_ebay_buyer_orders()` matches the contact's `nickname`, which no import wrote. The package now carries `buyer.username` and `mp_order_contact()` writes it (`commerce/ebay-orders.md`).
- An Etsy pull whose week held more than 50 pages of receipts read the same pages every pass. Receipts are now asked sorted by update time and the cursor moves to the last one read (`commerce/etsy-orders.md`).

## Which issue was opened?
- #12742: an eBay pull whose window needs more than 50 pages never moves its cursor; getOrders has no sort, so it needs state across passes, the question of #12689 (Amazon).

## Which screens were opened?
- On a sandbox with an eBay (sandbox, EBAY_DE) and an Etsy account and cached categories: Connections › eBay and › Etsy pages, the eBay and Etsy application drawers of the Connections list, Marketplaces with each account, its settings drawer (remote selects), Marketplace Products › This shop's products and › Listings; 1,440 and 390 px, light and dark. No overflow, no script error, nothing broken.
- Not opened: the attribute dialog of a paired category, the Imported orders card with an Etsy address notice, the account's connection test (no eBay or Etsy keys).

## What read clean?
- Sites, scopes, hosts, the RuName redirect, the deletion challenge, signature, key cache and status codes, location and policy choices, the category tree and aspects, item, group and offer bodies, the identifier text, listing verdicts and state, the bulk price and quantity request and verdicts, the order window, package money, status and shipment body.
- Etsy: the PKCE provider and x-api-key, shop choices, taxonomy and properties, draft, pictures, variations, inventory body, the inventory update that keeps other products, pacing by limit headers, receipt money, discount shares, the address-less notice, the shipment fields.

## What is left open?
- Not verified against eBay or Etsy: whether eBay renews a token without `scope` on the refresh request (none is sent), and whether Etsy takes a scaled property value (a size) without its `scale_id`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/marketplace-ebay.md, docs/memory/commerce/marketplace-etsy.md
