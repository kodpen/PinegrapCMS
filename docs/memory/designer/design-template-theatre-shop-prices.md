---
name: design-template-theatre-shop-prices
description: Theatre template 2.2.0: the seat plan, concession and Friends prices are listings of the shop's products; the groups inside Tickets, the level colours, pretty addresses beside the listings
module: designer
---

## Where do the Theatre's prices come from?
- From the products. `shop.php` makes `home_seats`, `production_seats` and `visit_seats` (the seat plan's levels), `visit_concessions` and `support_friends`. Before 2.2.0 the pages wrote the prices of `parts.php`, so a price changed in the shop stayed old on them.
- `$ticket_prices` and `$tier_prices` in `parts.php` are only what the products start with and the editor's sample.
- Each name links the product's page, where it is bought; Add to cart stays on the shop pages' own cards.
- Every card and line prints its own product's `__description` (`$shop_words`) and the reference price line. Before, every ticket card said the stalls' words. `pth-words` takes the gap after the description's last paragraph away.

## Why are there two groups inside Tickets?
- A listing reads one group. `seats` ("Seats by Level") and `concessions` ("Concessions") are under `tickets` and hold the same products, found again by their SKU. `ticket_catalog` lists all five, as a listing shows only direct members.
- A ticket added to the shop shows on the seat plan once it is put into Seats by Level.

## How does a level get its colour?
- Three swatches in the row, each with `show_if` `__loop_index` equal to 1, 2 or 3 ([[widget-conditions]], [[widget-loop-position]]): the order of the group is the order of the plan, stage first. A fourth ticket has no swatch.

## What does a site without the shop show?
- The listings are left out; the lead sentences name the levels and who pays less. No hand-drawn stand-in chosen by `ECOMMERCE`: a template opened with the shop off gets its listings all the same ([[design-template-feature-requirements]]), and both would show.

## What does the listing do to a production's address?
- With pretty addresses on for the Productions form, `/<production page>/<name>` opens the production: the listings have group navigation "none" and leave the address to the record ([[record-address-beside-product-list]]). The template ships with them off (`?r=`).

## Which tests cover it?
- `design_template_theatre_shop_test.php` (groups, listings, swatches), `…_public_test.php` (no price, band or tier by hand), `…_assembly_test.php` (reference line).

Related: docs/memory/designer/design-template-theatre.md, docs/memory/designer/design-template-theatre-map-events.md
