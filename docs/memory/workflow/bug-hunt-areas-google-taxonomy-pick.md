---
name: bug-hunt-areas-google-taxonomy-pick
description: Bug hunt of the Google Product Category picker (2026-12-09): leaf matches cut off, an id or "id - path" line found nothing, path spacing, a signed-out search read as "No results"
---

## Which area was it?
- The Google Product Category field of Add Product / Edit Product: `google_taxonomy_action.php` (its gate and JSON answers) and `pg_pb_google_taxonomy_locale()`, `_file()`, `_map()`, `_search()`, `_lookup()`, `_status()` in `product_builder.php`. Tests: `tests/google_taxonomy_test.php`.

## What was fixed?
- "garden" listed 5 of the 26 categories named after a garden, without "Lawn & Garden": the scan stopped at 4 × limit matches of any kind, and the children of "Home & Garden" filled it. It now scans on until the leaf matches fill the limit; path matches only fill what is left.
- A typed id ("371") or a pasted line of Google's own list ("371 - Home & Garden > ...", as in `assets/google_taxonomy/en-US.txt`) found nothing, though the field's help says to type the category or its number. A whole id now answers that one category; a number still never matches paths or other ids by its digits.
- A path typed with other spacing round ">" ("home & garden>kitchen") found nothing: the query is spaced as the list writes it (" > ", single spaces).
- A signed-out or expired session got the login page's redirect, which `fetch()` could not read as JSON, so every search said "No results". The endpoint answers 401 with `{error}` ("You have not logged in, or your session has expired. Please login."), which the combobox shows.
- `pg_pb_google_taxonomy_search()` takes an optional map (id => path) to search instead of the installed list, for tests.

## What was read and found clean?
- The gate is `validate_ecommerce_access()`'s rule (role below 3 or `manage_ecommerce`), the same as Add/Edit Product, answered in JSON.
- Turkish case and letters (İNTERKOM, ışık, çanta → canta) through `fold_keyword_for_matching()`; one letter or blank answers nothing (the combobox asks from 2).
- The locale is constrained to letters before it names a file; a missing or broken JSON file is an empty map and the field says the file is missing; a stored value not in the list, or typed text, is shown as stored; the stored option and the answers are escaped (`h()`, `encode_json()`, `textContent`).

## What is left?
- `ECOMMERCE_GOOGLE_TAXONOMY_LOCALE` is used as written: "TR" or "tr_TR" names a file that is not shipped and the field says so. Not changed: the config comment asks for the language code.
- A stored id no longer in the list prints as the bare number with no hint; the shipped list has not changed since 2021, so not changed.
