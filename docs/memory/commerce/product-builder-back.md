---
name: product-builder-back
description: "Create Product after a refused save: Go back (or Back) brings the ticked options, variant rows and price rules again from the hidden field #pg_pb_kept (product_builder.js)"
---

## Why does Create Product come back whole after a refused save?
- A refusal only the server makes (`pg_pb_validate_product_post()`: an SKU in use, a barcode, a quantity limit) is an error page with "Go back". The browser loads the screen again and gives the text boxes their values, but the option ticks carry `autocomplete="off"` and the variant rows are drawn by `assets/js/product_builder.js`.
- So the form's submit handler writes them into the hidden field `#pg_pb_kept`, and the script's first run reads it (`takeKept()`). The field has no name: it is never posted.
- Symptom before (issue #18730): the SKU box was filled, no option was ticked and every row had to be typed again.

## What is kept?
- The order of the attribute cards, the ticked options, each attribute's Default Option, the price rules as typed, and per row the SKU, name, price, stock, pictures, GTIN, barcode, its recurring boxes, and whether it was typed by hand.
- An option deleted meanwhile is left out; its rows go with it.

## When is nothing brought back?
- On a Create Product opened anew: the browser gives a field its value back only for the same entry of its history, so the field is empty and the screen too.
- When the variants switch came back off.
- When the browser keeps the whole page (back-forward cache), the script does not run again and nothing has to be brought back.

Related: docs/memory/commerce/product-builder-hunt.md, docs/memory/commerce/product-bundle-card-states.md
