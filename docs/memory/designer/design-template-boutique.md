---
name: design-template-boutique
description: Boutique template 1.3.0 (TR9): gift cards in the shop (Gift Cards group, the gift guide's fourth tab, the footer link), the home page's Google reviews in a section the widget owns, its features
---

## What did 1.3.0 add?
- A Gift Cards group (`gift_cards`, under Boutique, `sort_order` 5) with two gift card products, `PGB-5001` and `PGB-5002`, made with `'gift_card'` ([[design-templates-catalog-and-look]]); picture `bq-gifts-gift-card.jpg` for the group and both cards.
- It is not in `$categories`, so the header menu keeps its four categories; the footer's Shop list links it, and the Gift Guide shows it as its fourth tab, "A gift card" (widget `gift_cards`, `$card_gift`).
- `features`: `forms`, `commerce`; Publish switches on those that are off ([[design-template-features]]).

## Why do the gift cards carry the catalog's shared Details lines?
- `_pg_tpl_catalog()` writes one `details` list for every product of a catalog, so the cards also say "Gift-wrapped for free" and "Returns within 30 days". A per-product list would change the shared function, outside a template step; the operator edits the card's Details tab.

## Where are the Google reviews?
- Home page, between Eyewear & Watches and From the Journal: a wrapper `div` named "Google Reviews" holding only the `google_reviews` widget, whose own tree is the whole section (heading "Reviews on Google", rating, cards, Google's attribution) under `has_reviews`.
- The boutique has no sample testimonials, so nothing stands there until the Places key and Place ID are saved and Google returns reviews; the installer preview leaves it out ([[google-reviews-widget]]).

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. Opening the template again makes the Gift Cards group, as it is not there yet.

## Which tests cover it?
- `tests/design_template_boutique_test.php`: the group and its gift card columns, the tab and the footer link, the Google Reviews widget through `tests/helpers/template_threads.php`, the features and the version.
