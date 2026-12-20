---
name: design-template-bikeshop-shop
description: Bike Shop template's shop (#17102): one product per bike in every frame size, the card bound to the product's description, the home's shop sections as listings so a shop switched off draws none
---

## How are a bike's frame sizes sold?
- A bike is one product in every frame size (S, M, L, XL; no variant set: `_pg_tpl_catalog()` makes none): its description lists each size with its riders and says the workshop settles the size after the order. The product page adds a "Buying a bike?" band linking Frame Sizes and the fit request. Before #17102 each size was its own product: 16 cards for 4 bikes, "Frequently bought together" naming one bike four times.

## What does a shop card say?
- A shop card's words are its product's description (`__description`, raw rich text, `pbs-card-text` cuts it to three lines); before #17102 an unbound paragraph printed the first product's words on every card.

## What does the home show with the shop switched off?
- The pages are built the same with the shop on or off; the shop switch is read when a page draws (no `ECOMMERCE` in pages_public.php).
- The home's two shop sections are catalog listings in shop.php, which draw nothing with the shop off: `home_bikes` holds the workbench's whole shop column (title, rows, All Bikes, Find Your Frame Size), `home_parts` the whole parts strip (tiles, Visit the Shop).
- The empty shop column is hidden (`.pbs-bench-shop:not(:has(*))`) and the workshop column (`lg` `col`) takes the row. The workshop, bike fit, sizes, rides and news stay.
- Before #17102 a build-time `$shop_on` left the headings, buttons and tiles when the shop was switched off after the install.

## What does the shop page show with the shop switched off?
- Each group's section (header, lead, cards; Bikes also the size note with Find Your Frame Size and Ask for a Bike Fit) is the whole tree of its listing (`bike_catalog`, `part_catalog`, `accessory_catalog`, `voucher_catalog`); the "Ordering online" steps close `voucher_catalog`. With the shop off they draw nothing.
- The page's own tree keeps the header and the workshop box ("Your bike needs work?", Request a Service, Workshop Prices), worded without buying. Before #17178 the headings and steps stayed around empty listings (#17158).

Related: docs/memory/designer/design-template-bikeshop.md, docs/memory/designer/design-template-bikeshop-tests.md, docs/memory/designer/catalog-binding-disabled-no-output.md
