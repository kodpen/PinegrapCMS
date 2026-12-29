---
name: unit-price-shelf-label
description: The price per kilo or litre and the content on a printed shelf label: the Label Designer's two fields, the shipped label's own line, what a saved template sees (#23392)
module: product_label
---

## Where does a label's price per kilo or litre come from?
- `pg_product_label_notes()` (`includes/fn/product_label.php`), for all the products of `pg_product_label_data()` at once. It asks `pg_unit_price()` and `pg_unit_price_text()`, as the product page does; no label works it out itself.
- It is the figure of a visitor with no account and no offer code: at the offer price (`get_discounted_product_prices(false)`), in the shop's own currency. A manager's agreed prices, cart, market or picked currency never reach a label.
- Its words and separators are those of the site's source language (`pg_site_lang()`), as a customer reads the label: a Turkish panel of a German shop prints "Inhalt: 1 Stück".
- The offers are read once, and only when one of the products has a content; the content comes with the products' own query. A list of 100 products asks no more than one of 1.

## What do the Label Designer's two fields print?
- "Unit price (e.g. per kg)" (`unit_price`): "$21.60 / l". The name is the site designer's: "Unit price" alone is the product's own price in the panel ("Stückpreis" in German, not "Grundpreis").
- "Content" (`content`): "Content: 2.5 l", with its word, so that a label needs no typed "Content:" that would stay alone.
- On the canvas they show the product's own text, else the samples "0.00 / kg" and "Content: 250 g".

## What does a product without a content print?
- Nothing: `buildPrintHTML()` leaves out a text element without a text. No unit price either for a gift card, a donation, a zero price, or a content that is the base itself (1 kg); its Content is still printed.

## Which shops see the line of the shipped label?
- The shipped label is `DEFAULT_TEMPLATE` in `backend.src.js`; its line stands right of the SKU, bold, aligned right.
- A shop that never saved a template (`config.barcode_label_template` is empty) prints it at once.
- A shop that pressed Save Template holds a whole copy, even an untouched one: it prints as before. Reset to Default and Save Template, or dragging the field, brings the line. Architect (2026-12-29): labels a site drew itself stay as they are.

## Does the label's Price follow the offer?
- No: the `price` field is the stored price. It has no chip and the shipped label does not draw it, so only an old template can print it beside an offer's unit price.

Tests: `tests/product_label_test.php`, `tests/label_designer_field_names_test.php`.

Related: docs/memory/commerce/barcode-label-data.md, docs/memory/commerce/product-content-unit-price.md
