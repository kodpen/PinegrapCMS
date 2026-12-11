---
name: wishlist-hunt
description: Bug hunt of the wishlist (Favourites page, hearts, endpoint) on 2026-12-11, PR #15071: what was opened on a sandbox, what read clean, the open-amount donation left as issue #15076
---

## What was hunted?
- The core (`includes/fn/wishlist.php`, `wishlist.php`), the Favourites widget (`includes/fn/widgets_wishlist.php`), the heart script (`assets/js/pg_wishlist.js`), PR #15071 (2026-12-11).
- On a sandbox with the Online Store template published: `/favoriler`, a product page's heart, `/hesabim`, at 1440 and 390 px, light and the site's dark theme.

## Which states were seen, and what showed?
- Guest, no cookie: the sign-in note and the empty state with the shop link. Nine products of every kind (out of stock, backorder, open-amount donation, gift card, membership, a 255-character short description, a SKU with no spaces): the grid holds, the long name wraps in its card, out of stock shows "Out of stock" and no Add to Cart.
- Add to Cart: back to the page with the cart notice. Remove (form, no script): the row leaves. Add to Cart of a product sold out after the page was drawn: the catalog_detail error box above the list. Remove with a lapsed token: the site's 403 page, "Your session has expired".
- Sign-in from the page's link: back on `/favoriler`, the guest list moved into the account, the cookie cleared, the sign-in note gone. My Account links the page.
- Heart on a product page: pressed for a saved product, off and on again; no script error, no PHP notice in any page.

## What read clean in the code?
- Owner model, cookie start and follow, merge and its impersonation skip, token and rate checks, refusal codes, trim and the forget paths (account delete, product delete, kiosk), privacy export, prefetch exclusion, the widget's token escaping (`__price_formatted` is raw by `pg_sw_raw_token_keys()`), the heart script's retry on a lapsed session and its variant event.

## What was left?
- Issue #15076: Add to Cart on an open-amount donation (price 0) puts a 0 line in the cart, from a Favourites row and from a catalog card alike; which way it goes (to the product page, or no button) is one choice for both widgets.
- `^^__wishlist_count^^` counts the rows listed, so a list longer than `max_results` (default 100) shows the cap; the token is documented that way, not changed.

Related: docs/memory/commerce/wishlist.md, docs/memory/designer/wishlist-widget.md, docs/memory/commerce/wishlist-heart.md
