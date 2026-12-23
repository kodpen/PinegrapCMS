---
name: product-off-sale-hunt
description: Bug hunt of a product, variant or product group taken off sale for good (switched off or in the Recycle Bin): the offer's gift, links to it, Stock Planning; what read clean, what is left
module: ecommerce
---

## What happens to an offer whose gift is off sale?
- The gift is not given: `pg_offer_gift_product_join_sql()` (`includes/fn/ecommerce.php`) joins the gift's product only while it is on sale, for the automatic gift, the best offer and the claim button alike. The offer stays as it is and gives the gift again once the product is back on sale.
- Before, every view of the cart put the gift in and took it out again, with "… has been removed from your order because it is not currently available." each time.

## Does a link to an off-sale product count as broken?
- Yes, in the SEO link pass and the designer's AI check: the address answers 410 (`visitors/seo-link-router-parity.md`).

## Does Stock Planning still order it?
- No: it is listed for its stock with "Not on sale" and left out of New purchase order, as the low stock bell leaves it out (`erp/erp-stock-plan-screen.md`).

## What read clean?
- In the browser: shop lists, the group page, site search and the sitemap drop it; its own address answers 410 with "This product is not on sale at the moment."; a variant set shows the variants still on sale.
- A variant set with every variant off sale did not read clean: its classic pages answered 200 with nothing to buy (#18633) and the shop search listed it (#18682). Both are fixed (`classic-product-page-set.md`).
- In the code: wish list, product feeds, Merchant Center, back in stock notices, abandoned cart mails, order history's Reorder, cart quotes, the ERP product search and barcode lookup, and restore from the bin with its group and links.
- Every screen that switches a product off queues it for the marketplaces, which get quantity 0. The panel action `update_product_status` does not, but nothing calls it.
- There is no product comparison and no recently viewed list.
- A form's fee product and a booking's deposit product may be off sale on purpose (`designer/custom-form-payment.md`).

## What is left?
- Tag Cloud: a product sent to the Recycle Bin keeps its keywords in the cloud, while one switched off loses them (#18634).
- The deposit product picker (Settings › Bookings) and the form's fee product picker list products in the Recycle Bin (#18635).

Tests: `tests/offer_gift_off_sale_test.php`, `tests/seo_link_router_parity_test.php`, `tests/erp_stock_plan_screen_test.php`.

Related: docs/memory/commerce/classic-product-page-set.md, docs/memory/commerce/cart-product-changes-hunt.md, docs/memory/commerce/marketplace-listing-recycle-bin.md
