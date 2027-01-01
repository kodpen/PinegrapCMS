---
name: import-shop-posts
description: WordPress import: what WooCommerce's products, variations, coupons and orders in an "All content" export become, and how a product's old address finds the product the CSV made
module: importers
---

## What becomes of WooCommerce's posts in a WordPress export?
- "All content" exports them as posts. Variations, coupons and orders are left out (`pg_import_wp_skipped_types()`); a product is no article but its old address (`pg_import_wp_product()`).
- Before (2027-01-01) each became a public article of the chosen form, a coupon with its code as the title.
- A `product` post without WooCommerce's own fields (`_stock_status`, `_product_version`, `_regular_price`) is another plugin's catalogue: content, as before.

## How does `/product/coffee-mug/` find the product?
- The products CSV carries no address. The product's post is a redirect item (`data.from`, `data.product`); `pg_import_redirect_woo_product()` finds the product the CSV made by the post number both files hold (`woo:product:<id>`), and only when its SKU or name agrees, as every shop counts from 1.
- 30 days after the CSV those rows are swept: from then on the SKU alone tells it.
- So the order is: products CSV first, then the WordPress export. A product not found is a Skipped line that says so; the same file imported again adds what is missing.
- A variable product leads to its first variation, as Shopify's do.

## What is not brought over?
- Coupons, reviews of products, orders: no word in the report.

Tests: `tests/imported_shop_following_months_test.php`.

Related: docs/memory/platform/import-redirects.md, docs/memory/platform/import-wordpress.md
