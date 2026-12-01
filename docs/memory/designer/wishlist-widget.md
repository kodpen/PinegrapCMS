---
name: wishlist-widget
description: Favourites system widget (kind wishlist, widgets_wishlist.php): whose list it shows, tokens, flags, the two row actions and their hidden forms, page cache, My Account link, shop templates
module: widgets_wishlist
---

## What does it show, and to whom?
- Kind `wishlist` ("Favourites"), `_render_system_widget_wishlist()`, dispatched from `$account_renderers` (`designer.php`).
- The request's own list only: `pg_wishlist_merge()`, then one joined query on `pg_wishlist_owner_sql(pg_wishlist_owner(false))` and `pg_wishlist_product_live_sql()`, newest first, `max_results` (default 100, at most 500). Signed in: the account's list. A guest with the `pg_wishlist` cookie: their list (owner decision: guests open it before signing in). No cookie, or a page drawn for the search index, SEO score, preview or an e-mail (`pg_wishlist_widget_background()`: no merge, no owner): the empty state. Never another person's list.
- Drawing is pure (`pg_wishlist_widget_html()`); the renderer only reads.

## Why is it never cached?
- `pg_page_cache_personal('wishlist')` runs before every return: the file cache does not read the wishlist cookie, so a stored copy would reach other guests.

## Which tokens and flags?
- Row (loop_area), the catalog cards' names: `__id`, `__name`, `__short_description`, `__detail_url` (`pg_sw_catalog_detail_page_name()`, `#` without one), `__image_url`, `__image_alt`, `__price`, `__price_formatted` (offer price from `get_discounted_product_prices()`, strike block), `__original_price_formatted` (raw: money is markup), `__discount_percent`, `__reference_price`, `__reference_label` (read once per list); `__out_of_stock_label`; and `__added_date`.
- Static: `__wishlist_count`, `__login_url` (`_pg_acct_page_url()`: `login_page_id`, else the first page with a Login widget, else the legacy sign-in page, else the software root; `?send_to=` this page; every link bound to it gets `rel="nofollow"` from `pg_sw_stamp_nofollow()`), `__shop_url` (`shop_page_id`, else the first page with a catalog widget, else the legacy catalog page; the link drops when empty).
- Flags: `has_items`, `no_items`, `is_signed_in`, `is_signed_out` (in a Preview widget: the visitor chosen in "Preview as", `pg_wishlist_widget_signed_in()`; a signed-in Preview showed the sign-in note before #12762); row: `item_in_stock`, `item_out_of_stock`, `item_has_discount`. Static flags go on the static tree after the split; a row gets its flags and the list's.

## How do Remove and Add to Cart post?
- Bindings on a component btn or a `<button>`: `wishlist_remove`, `wishlist_add_to_cart` (`_sdBindingActionRows()`: buttons; a link lists it, to clear it). `_pg_wishlist_wire_actions()` makes the button `type="submit"` with `form="pgWlRemove_pgw{sid}r{pid}"` / `pgWlCart_…`; a link bound to one, one outside the rows, and Add to Cart of a product out of stock (tracked, none left, no backorder) are dropped.
- The hidden forms follow the widget, never inside a card, list or table row. Remove: `wishlist.php` `action=remove`, `product_id`, token, `send_to` this page. Add: `catalog_detail.php` with the catalog card's fields, `next_url` = this page `?cart_added=<id>` (the catalog notice, `pg_sw_cart_toast_script()`).
- Messages node `catalog_detail`: a refused add to cart comes back here with its error.

## Default layout?
- Only the JS starter (`case 'wishlist'` in `_buildStarterTree()`): heading, signed-out note, empty state with the shop link, card grid. Like every account kind: no PHP default tree or server fallback; templates use `'tree' => 'starter'`.

## Where is it linked?
- My Account: `__my_account_wishlist_url` (`pg_wishlist_widget_page_url()`: a page with the widget the visitor may open, of the drawn design first, then the published one, like the other account links, #4897). Starter link, `SW_MY_ACCOUNT_TOKEN_GROUPS`.
- Store, boutique, bookshop, hello templates: page `favourites` (public folder, `requires` ecommerce, noindex like the cart), an account card or link, and a footer link `{{page:favourites}}`: a guest's way in, as their My Account link is empty and that page asks them to sign in.

Related: docs/memory/commerce/wishlist.md, docs/memory/designer/system-widget-bindings.md
