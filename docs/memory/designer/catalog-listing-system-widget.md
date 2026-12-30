---
name: catalog-listing-system-widget
description: catalog_listing system widget defaults (PHP and designer JS), a card's own flags, group cards (browse/select), group scope rules, the subtree helper (no recursive SQL) and group price range rules.
---

## What are the catalog_listing defaults?
These must agree in PHP (`_render_system_widget_catalog_listing()`, `includes/fn/widgets_catalog.php`) and the designer (`_swTypeDefaults()` and the settings panel, `style_designer.js`):
- `group_navigation` = `'drill_down'` (what the legacy catalog page always did; an explicit `'none'` / `'page'` / `'variant_sets'` is kept; the last: [[catalog-list-variant-sets]]).
- `order_by_field` = `'sort_order'`.
- `empty_message`: a new widget gets `_sdT('Product not found.')` written into its config; the renderer's fallback for an empty setting is `lang('No products found.')`. The two texts differ.

## Which flags does a card read from its own row?
- `pg_catalog_row_flags()`: `catalog_item_has_image`, `catalog_item_has_short_description`, `catalog_item_has_price`, `catalog_item_is_featured` ("Row: the product or group is featured": `__featured` is '1', for a product in the group it is listed from, for a group its own setting). "Show only when" on an element of the card, e.g. a "Most chosen" mark; `tests/catalog_listing_paging_option_test.php`.
- Beside them `has_rating` / `no_rating` ([[catalog-rating-tokens]]) and `is_bundle` / `has_bundle_saving` (`commerce/product-bundles-storefront.md`).

## How do group cards behave per `display_type`?
- `browse`: link `{listing page}/{address_name}` (the group opens on the same page; with `group_navigation = 'page'` on the chosen page, under the visitor's filter: `catalog-filter-into-groups.md`); Add to Cart stripped.
- `select`: link `{detail page}/{address_name}` (opens in product detail); Add to Cart stripped.
- A product card drops Add to Cart for a product out of stock and for an open-amount donation (`selection_type = 'donation'`, price 0: `pg_catalog_product_open_amount()`); its link leads to the product page, where the amount is typed (#15076, `commerce/list-add-to-cart-open-amount-donation.md`).
- `select` group and product links become `#` when the `detail_page_id` setting is missing. That is a missing setting, not a code bug.

## Which groups are in scope?
- Normal browsing: only DIRECT members (folder-list UX).
- Search or any active filter: the whole subtree.
- Price range and filter options: ALWAYS the whole subtree; under a filter a card's range is that of the matching products (`catalog-filter-group-cards.md`).

## How is the subtree computed?
- Shared helper `_pg_catalog_group_subtree_ids($root_ids)` → `root => [self + all descendant groups]`; cycles and depth are guarded.
- Every place that needs a subtree (listing scope, attribute filter panel, group search, price ranges, feeds) walks `product_groups` in PHP through this helper and an `IN (...)` list. There is no recursive SQL CTE in the code: it runs on every render, and MySQL 5.7 has no CTEs.

## How is the group price range computed?
Same three rules as legacy `get_price_range()`: subtree recursion + discount application + exclude `selection_type='donation'`.

Related: docs/memory/designer/catalog-binding-disabled-no-output.md
