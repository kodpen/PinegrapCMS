---
name: shop-opened-on-old-site-hunt
description: Bug hunt of a two-year-old company site that starts to sell (#19040): first shipping zone, no tax zone, set-up card, Create Page; what read clean, what was left
module: store_zones, commerce_settings_fold, launch_journey
---

## What was walked?
- A sandbox with a company site from the Construction template (61 pages), the shop off, no tax zone, shipping zone or method, 1,500 contacts, 600 form records, two years of visits, three staff accounts; then the shop switched on, set up, its pages made from the Store template, two bank transfer orders, one cancelled, the shop off and on again.

## What was fixed?
- A product made before the first shipping zone was never offered a zone and shipped nowhere for ever: the checkout refused it, also after the zone was made. `pg_store_zone_save()` gives the store's first zone to every shipped product that has none (`pg_store_zone_first_products_sql()`); All Shipping Zones and the Site Log say to how many. It holds for the screen, the Site API and Pinegrap AI. A later zone is given to no product, as before.
- Tax on with no tax zone charges no tax, a product's own rate included (`pg_order_line_tax_rate()` needs a zone's rate), and Shipping on with no method refuses every shipped order; nothing said so. The Store and Shipping rows of Site Settings › Ecommerce ask for attention and lead to the zones and methods (`ui/settings-ecommerce-row-lines.md`).
- The set-up card of a company never asked for payments once it sold, with cards on and no gateway: `ui/launch-journey-catalogue.md`.
- A catalogue or cart page made with Create Page on a site designed in the Page Design Studio was an empty page: `ui/create-page-hunt.md`.
- Site Settings said what the switch does only after the shop was off: `ui/settings-ecommerce.md`.
- Tests: `tests/shop_opened_on_old_site_test.php`.

## What read clean?
- The Store template on a site with a home page: its pages come as drafts under free names, the old home page stays, its products get the zones.
- Staff rights given without a shop: a manager gets the shop's screens, a role 3 user nothing until the Commerce right is given; reports ask their own right. No right for orders without prices exists (`workflow/decisions-made-product-211.md`).
- A guest order of an address that is a contact for two years: placed, a contact of its own, the old contact unchanged.
- The dashboard, the shipping, order, customer and visitor reports with one order and no earlier sales: no warning, no division by zero.
- Shop off: product addresses leave the sitemap and answer 404, group addresses too, cart and checkout draw nothing, headers lose the cart link. On again: the same sitemap and pages, no setting lost.

## What was left?
- Issue #19046: a new order whose estimated ship or delivery date is today reads Shipped or Delivered to staff and is missing from "To ship". A method saved without a transit time does it at once.
- A hand-written product or category in a page stays while the shop is off (#18982).
- Not tried: a variant set and a product that is not shipped made by hand, e-mails in a mail reader, a card payment, the ERP.

Related: docs/memory/ui/site-features-off-hunt.md, docs/memory/commerce/shop-off-classic-pages.md, docs/memory/ui/zone-no-country-and-fee-help.md
