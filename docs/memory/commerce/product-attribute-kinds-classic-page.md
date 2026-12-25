---
name: product-attribute-kinds-classic-page
description: The classic product page (Catalog Detail page type) draws a choice by its attribute's kind over the select that is still posted; struck options, own layouts, a quality's dot
---

## How does the classic product page draw a color, a swatch or buttons?
- `get_catalog_detail.php` prints its rows and selects as ever. For the kinds color, swatch and button, `includes/fn/product_choices_classic.php` gives each option its markup (`look`) in the page's JSON, and `assets/js/pg_product_choices.js` puts a radio group over the select. The select stays the field that is posted.
- Kinds number and yes/no stay a select; an option without its color or picture is a button with its label.
- A page with only text attributes prints the same markup, loads no further file and asks no further query (`tests/product_choices_classic_test.php`).

## Why is `software.init_product_attributes()` not changed?
- It already refills each select with the options that exist with the other choices and triggers `attribute_update` on the body. The new script reads that state: an option missing from the select is struck. So the script every site loads stays the size it was.

## When is an option struck through, and how does a shopper get out?
- When the select no longer holds it. Its name says "Not available with {option}": the first chosen option no product has beside it, or all chosen ones where only together they leave none.
- A choice the script made itself (the only option left) strikes others too; the row's Clear button frees them, as it did with the selects.
- An option out of stock is not struck.

## What happens with a site's own layout file?
- The script draws only over a `select` inside `.attribute_<id>`. A row without one is left alone; if the script cannot load, the selects stay.
- The chosen option's name is added to the row's `label` or `strong`, whose closing colon is cut first.

## Where does a quality's dot come from?
- `pg_product_choices_quality_lines()`: one query more, only where a product shown has a color or swatch quality. The plain lines (`pg_product_several_lines_of()`), read by feeds and lists, are unchanged.

Related: docs/memory/commerce/product-attribute-kinds-model.md, docs/memory/commerce/product-attribute-no-thanks.md
