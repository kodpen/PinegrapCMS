---
name: catalog-list-variant-sets
description: Catalog List "None (products and variant sets)" (variant_sets): a variant set as one item of a list that opens no groups, its count, the ready designs' lists that use it
module: widgets_catalog
---

## What does the setting do?
- "Group navigation" has "None (products and variant sets)" (`variant_sets`) beside "None (products only)" (`none`). The list draws its group's products and, before them, every variant set directly in the group (a product group with `display_type` `select`); category groups (`browse`) are not drawn and nothing opens in place.
- `none` means what it always did, and no setting of a running site is changed: only a site made from a ready design afterwards gets the new value.
- A set's card is the group card of any list: the set's own name, picture and price range, its link the page where a variant is picked, no Add to Cart and no heart.
- A set of donations alone shows the range of its suggested amounts, as the donation cards beside it do; under `drill_down` and `page` donations stay out of every range, so its card has no price (`_pg_catalog_range_rows()`).
- `drill_down` could not do it: it draws the categories too and reads the last part of the page's address.

## How is a set counted?
- As an item of the list: in "Most products" (`max_results`), the pages, the offset and `^^__result_count^^`. A strip of four with one set shows the set and three products (`_pg_catalog_sets_page()`).
- Under a search or a filter the list reads the groups below it too; the variants of a set whose card is drawn are then left out, so a set is not there twice.
- A list of the whole shop (no group) draws no set: it shows the variants one by one.

## Which lists of the ready designs use it?
- Every list of one group that opens no groups, but:
  - a list of one product (`max_results` 1: a course's buy box, a plan, a "From" price): its place is one product's.
  - lists whose rows are tied to one product by hand: Store's `home_look_pins` and `home_look` (by SKU), Theatre's `home_seats`, `production_seats`, `visit_seats` (the seat plan's levels, by place).
- A card of such a list needs its name linked to `__detail_url`, as a set's card has no other way on. Bikeshop's `home_parts` lists bare names and links none.

## What was the symptom?
- A shop owner of a site made from a design made a variant set (sizes of a shirt) and no list showed it: 33 designs' lists showed products only (#22784).

Tests: `tests/design_template_variant_sets_test.php`. Related: [[catalog-listing-system-widget]], docs/memory/commerce/new-item-lists.md
