---
name: describe-widget-placement
description: Where "Describe it" and "Describe the page" place the catalog, blog and booking system widgets: the kind each drawn box carries, the noun-alone rule, and the run's one page per widget (#17165)
---

## What went wrong?
- On dev (2026-12-20) a shop made with "Describe it" showed the whole product catalog, sample products included, on four of six pages (home, Products, FAQ, Shipping). The model's boxes carried a heading only, and the reader read a catalog from any heading starting with a catalog word ("Ürünlerimizi inceleyin", "Ürününüz ne zaman gelir?").

## How does a box drawn from words get its kind now?
- The describe prompt asks each box for `kind`, one of the reader's KINDS (`pg_sketch_ai_kinds()` in `includes/fn/sketch_ai.php`, the same list as `KINDS` in `assets/js/pg_sketch_reader.js`; a test compares them). It says catalog, blog and booking go only on the page that is for them.
- `pg_sketch_ai_boxes()` keeps a known kind, '' otherwise. The editor stores it on the sketch box with `from: 'words'` (`keep()` in `_sdSketchAiHost`, kept by `_sdSketchClean()`), and the reader takes a given kind over every rule.
- Without a kind, a `from: 'words'` box names a system widget only with the widget's noun alone (`sketch-reader.md`). Hand-drawn boxes read as before.

## Which page of a run gets a widget?
- `owners()` in `assets/js/style_designer_siterun.js`: for each widget, the first plan page whose name or address is its noun alone (address `urunler`), else the first whose name or address holds it; none when no page does.
- Before a page is built, `keepWidgets()` turns another page's widget boxes (given kind, or noun-alone heading) into `cards`. Only the products page gets the catalog; a run with no products page places none.

## What is still open?
- The pages a shop needs (product detail, cart, checkout, account) are #17170, the plan `plans/site-complete.md` (SC1-SC3).
