---
name: product-content-screen
description: The Content switch of the product screen (Content amount, Unit and the live unit price line): where it stands, when it is offered, how a typed amount is read, what a save writes and refuses
module: product_content_screen
---

## Where is a product's content typed?
- Product screen, "Name and price", the "Content" switch under Compare-at Price: Content amount, Unit and one line that says the unit price ("$359.60 / kg") (#19491, PR #22867). Before, only the database could hold one.
- A variant set: each variant has its own on its edit screen. The row is hidden while a set is being created (`pg-pb-single-only`), and what is left in it is neither checked nor written.
- A gift card and a donation never show a unit price: the row goes away as soon as one is chosen, and the save keeps the stored content. A bundle and a subscription have the row.

## What does a save write and refuse?
- `pg_content_columns($_POST)`, for the create and the edit: both columns, none at all when the form did not post them (one opened before the upgrade, another caller), `false` for a content to refuse. The API and the import name neither column, so they leave it as it is.
- Switched off, or both boxes empty: no content. The switch's help then says the save takes it away and what stays.
- Refused (`pg_pb_validate_product_post()`, before anything is written): zero, below zero, letters, more than eight digits before the mark or four after, an amount without a unit, a unit without an amount. The script holds such a save back with the red field in view.
- Two people on one product: amount and unit are one group in `pg_pb_untouched_columns()`, so a save never pairs one person's amount with the other's unit, and a save that changed neither leaves both.
- The audit log names `content_amount` and `content_unit` with the values before and after. Products keep no older versions.

## How is a typed amount read?
- As a price box: a comma or a point, "0,75" and "0.75" are the same. "1,250" is 1250 in an English panel and 1.25 in a Turkish one; where a mark was read as grouping the line starts with "Content: 1,250 g".

## What does the line say?
- The price a visitor with no agreed price and in no market is shown, worked out on the server by `pg_content_line()` with `pg_unit_price()`; `assets/js/product_content.js` asks `api.php` `product_unit_price` 400 ms after typing and holds no rule of its own.
- It counts from the price as typed, before the save. With an offer on the product: from the offer price while the typed price is the stored one, else from the typed price; it names that price in both cases.
- A bundle priced as the sum of its products: from its stored price; one not saved as such yet says the price comes with the save.
- No unit price: it says why. The reason is the fourth parameter of `pg_unit_price()`, never a second check.

## Why is the box called "Content amount"?
- "Amount" is an amount of money in the panel ("Tutar" in Turkish).

## How wide are Content amount, Unit and the other short fields?
- By their row, not the window: `.pg-pb-quarter` is a quarter of the row from 36rem, half under it, all of it under 17rem; `.pg-pb-third` (GTIN, MPN, Barcode) a third from 28rem, else all. Plain `width` arithmetic in `pg_pb_render_styles()`, no query container. A new short field of the product screen takes one of them, never `md:col-3` or `lg:col-3`.
- Why: beside the open Assistant column a 1280 px window leaves the row 245 px; a quarter by the window showed no unit, "33" for 330, and no weight (issue #23050). The narrowest text room is now 81 px for the unit (`adet` needs 30).

Tests: `tests/product_content_screen_test.php`, `tests/product_screen_card_width_test.php`.

Related: docs/memory/commerce/product-content-unit-price.md, docs/memory/commerce/unit-price-shop-window.md
