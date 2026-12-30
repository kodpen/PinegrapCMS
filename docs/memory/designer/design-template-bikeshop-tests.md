---
name: design-template-bikeshop-tests
description: Bike Shop template's tests: what the likeness and widget map tests measured (TG5 trial), why the home's bikes are a catalog listing, the shared lists it is on
---

## Why is the home's bike list a listing?
- The widget map test refused hand-drawn bike rows with their prices on the home. The home's "Newest bikes" is `home_bikes` (shop.php): a `catalog_listing` of the Bikes group in sort order, three items, each row the product's picture or, without one, the group's steel tile, name, the product's own description (`__description`, cut to three lines by `pbs-card-text`) and price, with the column's title and buttons in the widget so the shop off draws none of it (#17102).
- The parts strip is `home_parts`, a listing of the Parts group holding the whole section: the Parts tile names the listing's products, the other tiles the sample's; no prices, they stand in the shop's listings.

## Why does a home bike row show its description, not its sizes?
- A product has no field for its frame sizes (they end its description). Until #17161 the row printed "Frame sizes S · M · L · XL" from the template's `$frame_sizes`, the same on every row, and `home_bikes` was on the loop text test's known list ([[design-template-loop-text]]); now the row's words come from each product and it is off the list.

## How does it pass the guard tests?
- Likeness ([[design-template-likeness]], TG5 trial, 2026-12-19): home 3 runs and 22 sentences, signature pages 7 runs and 80 sentences, both 10 and 86; it shares no run and no sentence with any of the 56 other templates in any profile. Nothing was changed for it.
- Widget map ([[design-template-widget-map-test]]): every `features` word has its widget; the one fault (a bike's price written on the home) was fixed by `home_bikes`. It is on neither test's list.

## Which shared lists is it on?
- Collection forms (`blog_new`, `ride_new`, `staff_entry`, each `schema_type` ItemPage but the blog's), account e-mails, submitter name, text contrast, consent and privacy (`bikeshop-sr-consent`, `bikeshop-fr-consent`), date rules `min_date` today (`bikeshop-sr-dropoff`, `bikeshop-fr-date`, `bikeshop-ride-date`), booking (23 templates), theme suggestions table.
- Tests: `design_template_bikeshop_test.php` (data, page keys) and one per part; `…_assembly_test.php`: offered at 147, pages in order with `account.php` last, widgets once and placed, placeholders, shop links, search sections, `pbs-` rules, fonts, five comment threads and the reply e-mail card, booking, samples, the home.
- `…_shop_test.php` pins one product per bike, the card bound to `__description`, the home's shop sections as listings and the product page's size links (#17102).
- `…_public_test.php` pins the workbench without the shop and the drawings carrying the marks of their lists, every table key explained (#17102, #17103).

Related: docs/memory/designer/design-template-bikeshop.md, docs/memory/designer/design-template-likeness.md, docs/memory/designer/design-template-widget-map-test.md
