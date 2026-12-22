---
name: design-template-veterinary-shop
description: Veterinary shop: health plans that renew every month beside the year paid at once, where their cards stand, favourites, the parcel link, what a site without the shop shows.
module: designer
---

## Which health plans renew by themselves?
- The Monthly Health Plans group (`plans_monthly`): a product per plan of `$plans`, SKU `VET-PLAN-…-MONTHLY`, at the monthly price, `recurring` Monthly, charged until the owner cancels it under My Account. The Health Plans group (`plans`) stays the same plans for a year paid at once, which does not renew.

## Where do the plan cards stand?
- Home (`home_plans`) and Health Plans (`health_plan_list`) list the monthly group; the shop page lists the year plans (`plan_catalog`) and pet care (`care_catalog`). All are `catalog_listing` widgets drawn by `$shop_listing()` and `$shop_card()`, with the reference price and the favourite button.
- The hand-drawn plan cards left, with their sign-up link per plan and the "Most chosen" mark: a listing has no featured flag to bind. The Health Plans page opens `plan_join` with one button.
- Without the shop the two widgets are not made; the page keeps what every plan includes, how a plan starts and the sign-up request.

## What else came with 1.4.0?
- `favourites` (`wishlist` widget, `requires => ecommerce`), linked from the footer and My Account only while the shop is on; My Subscriptions in My Account.
- "Track Your Shipment" (`track_shipment.php`) in the footer while the shop is on: pet care products are posted.

## What about a site that already has the catalog?
- `_pg_tpl_catalog()` makes a group that is missing with its products, so opening the template again adds the monthly group; it adds nothing to a group the site has.

Related: docs/memory/designer/design-template-veterinary.md, docs/memory/designer/design-template-shop-reference-track.md
