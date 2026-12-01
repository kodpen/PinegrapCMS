---
name: bug-hunt-areas-wishlist-2
description: Second wishlist (Favourites) bug hunt, 2026-12-01 (PR #12762): the parts the first left and the Favourites page on a sandbox; what it fixed and read clean
---

## What was the area?
- Given on 2026-12-01: `wishlist.php`, `includes/fn/wishlist.php`, `widgets_wishlist.php`, the wishlist parts of `widgets_cart.php`, `widgets_account.php`, `user_write.php`, the visitor's Favourites page and the panel's Favourites count. The first hunt (`bug-hunt-wishlist.md`) had read the core, the endpoint, the heart script and the widget.
- Read anew: the heart's server side (`_pg_catalog_wishlist_heart()`, the strip, the drop), the API's `GET /customers/{id}/wishlist`, the privacy export and erase rows, kiosk's cookie clear, the product's Performance card.

## What did it fix?
- The designer's "Preview as" a signed-in visitor drew the Favourites widget signed out (the "sign in" note and link): it read the request's account, which a background render never has. Now `pg_wishlist_widget_signed_in()` gives a Preview widget the chosen visitor; the list stays empty.
- Edit Product's Performance card showed "0 carts" and "N reviews" in English on a Turkish panel: the counts go through a closure the language check does not read. Translated; `tests/product_insights_test.php` reads every `$count('…')` phrase against the Turkish shards.

## What was opened as an issue?
- None.

## What was read clean on the sandbox?
- Store template installed on `setup_sandbox.sh`, page `favoriler`, a guest list of six (an out-of-stock product, one on backorder, a donation, products without offers): 1440 and 390 px, light and dark, no page wider than the window, no script error.
- Remove (back to the page, the row gone), Add to Cart (back with the "added to cart" notice, the query taken off), the empty state with its shop link, the sign-in link with `send_to`, the guest list merged into the account at sign-in and the cookie cleared, the My Account link to the Favourites page.

## What was not reached?
- A real Preview window: the Preview's answer was read from `designer/preview_widgets` with `preview_as.visitor` signed in and out.

Related: docs/memory/workflow/bug-hunt-wishlist.md, docs/memory/designer/wishlist-widget.md, docs/memory/designer/designer-preview-as-viewer.md
