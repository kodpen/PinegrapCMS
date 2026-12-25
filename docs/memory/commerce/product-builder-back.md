---
name: product-builder-back
description: "Create Product after a refused save: Go back (or Back) brings the options, variant rows, pictures and bundle rows again from the hidden textarea #pg_pb_kept (product_builder.js)"
---

## Why does Create Product come back whole after a refused save? (#18787)
- A refusal only the server makes (`pg_pb_validate_product_post()`: an SKU in use, a barcode, a quantity limit) is an error page with "Go back". The browser loads the screen again and gives the text boxes their values, but the option ticks carry `autocomplete="off"` and the variant rows are drawn by `assets/js/product_builder.js`.
- So the form's submit handler writes them into `#pg_pb_kept` (`keptState()`), a hidden textarea without a name: it is never posted. The `pageshow` handler reads it: `readKept()`, `takeKept()`, `renderMatrix()`, `takeKeptRecurring()`.
- Symptom before (issue #18730): the SKU box was filled, no option was ticked and every row had to be typed again.

## Why a textarea, and why on pageshow?
- Chromium gives `type="hidden"` inputs nothing back; a textarea, hidden or nameless too, gets its text. It does so after the scripts and `DOMContentLoaded`, before `pageshow`: a first run of the script reads an empty field.
- A switch the browser puts back sends no event, so its panel stays closed; the handler sends `change` for every `collapse-switcher` that differs from the page as drawn.

## What is kept?
- The order of the attribute cards, the ticked options, each attribute's Default Option, the price rules as typed, and per row the SKU, name, price, stock, pictures, GTIN, barcode, its recurring boxes, and whether it was typed by hand. Edit Product's option ticks come back the same way.
- An option deleted meanwhile is left out; its rows go with it.
- The Pictures card's tiles in their order (`keptPictures()`, `takeKeptPictures()`) and, on Edit Product, the Bundle card's rows (`window.pgBundleCard` in `assets/js/product_bundle.js`), whatever the variants switch says (issue #18791). The server draws the saved ones, so one taken off before the refused save is taken off again.
- A new card whose rows a script draws goes into `keptState()` too.
- A SKU or name typed in a row keeps its mark when the table is drawn again (`renderMatrix()`); before, the second option ticked after it wrote the made one over it.
- The assistant's fill and its "Undo" use the same state (`workspace/assistant-screen-fill-product.md`).

## When is nothing brought back?
- On a Create Product opened anew, and in Chromium after a reload: the browser gives a field its value back only for the same entry of its history.
- When the variants switch came back off.
- When the browser keeps the whole page (back-forward cache, `event.persisted`): the rows are still there; only the finished submit is forgotten, so leaving asks again.

Related: docs/memory/commerce/product-builder-hunt.md, docs/memory/commerce/product-bundle-card-states.md
