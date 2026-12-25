---
name: store-pages-speed-census
description: Speed census of the shop's visitor pages (product, catalog, search, My Account, checkout, receipt, home): queries with 1 and 45 rows, CPU, time, the excess and the cut that comes first
---

## How was it measured?
- Sandbox, 2026-12-25, development with #20835: every statement counted, median of 5 (a posted step once). Cart, express order: `order-pages-query-count.md`.
- Out: signed out, in: a customer; 1 → 45 rows. ms: CPU / time, 45 rows, out.

## Which pages come first?
| Page (file) | Out | In | ms |
|---|---|---|---|
| 1 Payment, posted (`submit_order.php`) | 332 → 1,608 | 338 → 1,615 | 57 / 187 |
| 2 Catalog, classic, groups (`get_catalog.php`) | 173 → 440 | 228 → 495 | 17 / 53 |
| 2 the same, products | 172 → 351 | 227 → 406 | 16 / 47 |
| 3 Shipping method (`get_shipping_method.php`) | 175 → 398 | 224 → 447 | 19 / 57 |
| 2 Product, classic (`get_catalog_detail.php`) | 180 → 315 | 235 → 375 | 15 / 50 |
| 4 Site search, classic (`get_search_results.php`) | 155 → 199 | 298 → 342 | 12 / 42 |
| 5 Order preview (`get_order_preview.php`) | 184 → 228 | 239 → 283 | 16 / 42 |
| 5 Receipt / View Order, classic | 148 → 192 | 191 → 235 / 205 → 245 | 16 / 43 |
| 6 Product, designed; 45 variants the same | 185 → 188 | 239 → 241 | 35 / 75 |
| 4 Site search, designed | 120 | 246 | 20 / 55 |
| 2 Catalog, designed | 113 → 158 | 151 → 196 | 31 / 66 |

## What is the excess, and the cut?
- 1: 29 queries a line. `pg_order_complete_lines()` 15, `pg_stock_hold_place()` 5, `pg_cart_checkout_shipping_check()` 6, taxes, stock check and receipt 1 each. Cut: the zones as in 3, and campaigns, webhooks, bundles and marketplaces read once an order: about 530 fewer. Stock writes stay a line.
- 2: the group menu. Classic: 3 a group (`get_product_groups()` 2, `get_catalog_item_address_name_from_id()` 1). Cut: one read of the groups with their addresses, 135 fewer. Designed: 1 a group, 45 fewer.
- 2, the list: an address a row, and for a group 2 more in `get_price_range()`, which takes rows read ahead (`_pg_sw_search_groups_read()`): 45 and 130 fewer.
- 3: 5 a line, `validate_product_for_destination()` asking one address's zones each time. Cut: `pg_db_keeping()` and `pg_product_shipping_zones_keep()`, 220 fewer.
- 4: an address a product, 44. Signed in, `pg_folder_private_access()` and `pg_folder_edit_access()` walk up from each folder, 2 a level: 130 of 298, 12 to 71 on the other pages. Cut: the user's `aclfolder` rows once and `pg_folder_access_tree()`.
- 4, Search Type "simple", classic: 3 more for each searchable page of the site, 166 → 304 with 46 more pages.
- 5: preview, an `UPDATE` a line in `update_order_item_taxes()`, also when nothing changed. Receipt and View Order, one read a line in `pg_product_form_order_pieces()`. One read each, 44 fewer.
- 6: offers and comments read two to four times, 43 repeats.

## Which grow with nothing?
- In: My Account 221 classic, 158 designed; tickets 168; addresses 157 / 104; favourites 119; inbox 104 (empty); Order View, designed, 172. Out / in: shipping address 119 / 168; billing 120 / 170; home 100 / 149 classic, 137 / 173 designed; content page 110 / 165 classic, 69 / 101 designed. None is under 60: the frame is 69 to 110.

## What is asked of the architect?
- `pg_db_keeping()` around `get_page_content()`, tried: designed product 188 → 153 out, 241 → 196 in; search, in, 342 → 249 and 246 → 178; My Account 221 → 171. The HTML was not compared.
- `ws_mail_conversations` KEY (`user_id`), designed My Account: `EXPLAIN` ALL, 50,000 rows, 5.5 ms; with the key 1 row.

## Which open PRs hold the files?
- `submit_order.php` #20861, #20642; `order_completion.php` #20836, #20807, #20851; `get_catalog.php` #20865; `ecommerce.php` #20836, #20807, #20876; the other files in the table: none.

## Which trap does a new measure meet?
- OPcache of 128 MB was full at 828 files: My Account took 55 to 85 ms of CPU, not 15, as `pg_credit_staff_void_lines()` loads every language even without a card.
- Groups changed in SQL leave a stale `catalog-reach.json`: raise `page_cache_generation`.
