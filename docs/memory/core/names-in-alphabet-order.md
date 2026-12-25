---
name: names-in-alphabet-order
description: Lists that order names in PHP or JavaScript in the panel or page language, so ç, ş, İ, ö, ü do not stand after z: which compare to use, numbers inside names, form list filter values
module: geo
---

## Which compare puts names in order?
- PHP: `pg_geo_label_compare($x, $y)`; a list of rows by one field: `pg_geo_sort_by_label($rows, $key)`, which keeps equal names in their order. Never `strcmp()`, `asort()` or `sort()` on a name: they compare bytes, and every letter outside ASCII is a byte above z.
- Names that carry numbers ("Depo 2" before "Depo 10"): the third argument, `pg_geo_label_compare($x, $y, true)`.
- JavaScript: `localeCompare(b, lang)` or `Intl.Collator(lang)` with `document.documentElement.lang`. Without a language the order is the browser's, not the panel's.
- An empty or malformed tag (`tr_TR`) makes both throw a RangeError, and a script run in Node has no `document`: `pg_designer_activity.js` and `designer_canva.js` compare inside a `try` and fall back to no language.
- SQL: `ORDER BY` under `utf8mb4_unicode_ci` puts č and ch among c. `pg_language_collation($language, $charset)` names the language's own collation (the catalogue's "Name: A → Z", `commerce/central-eastern-europe-shop-hunt.md`).
- First letters: `pg_initials_upper()` in PHP; `mb_strtoupper('i')` is I in every language.

## How are the values of a form list view's browse and dynamic fields ordered?
- `pg_geo_sort_filter_values()`: a date, date and time or time field by its stored value; elsewhere numbers first by their size, then texts in the language's order. Only the order changes: names, links and the chosen value are as stored.
- The keys (the value in lower case) are kept. `array_multisort()` renumbered keys that are whole numbers, so a pick list with the options 1, 2, 3 did not follow its option order.

## What was looked at and left?
- `ws_assignment_check()` suggestions: people of equal load stand in the pool's order; no name is compared there.

Related: docs/memory/ui/explorer-locale-order.md, docs/memory/ui/list-label-sort.md
