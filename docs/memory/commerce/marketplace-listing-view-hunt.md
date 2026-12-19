---
name: marketplace-listing-view-hunt
description: Bug hunt of the Listings view of marketplace_products.php (2026-12-19): Turkish ı in the category search, refusals naming their article, what read clean and was left
---

## What was fixed?
- Category search: "kadin" or "KADIN" found no "Kadın" path, since utf8mb4_unicode_ci keeps ı apart from i. `mp_articles_category_where()` now builds the words' condition with `pg_list_search_where()` (I, İ, ı, i folded; `%`, `_`, `\` literal). Test: `tests/marketplace_listing_articles_test.php`.
- "List on the marketplace" on many ticked cards: the refusals stood alone and identical ones were merged ("The marketplace requires Brand..."), so no card could be told. `mp_articles_refusal_text()` leads each with the article's title, else its code; one article keeps the bare reason.

## What was left?
- Nothing open. A category whose attribute list is empty stayed "Attributes not read yet" under "Answers needed"; since step 11.0.337 the read time on `marketplace_categories` records "read, none" (`marketplace-category-attributes-read.md`, #16659).

## What read clean?
- `mp_articles_state()` against `mp_listing_items()`: the same required test (mandatory, not variant, blank is no answer). Picture, stock, barcode and variant refusals are not states; "List" checks them first.
- Filter counts and the list use the same `mp_articles_filter_states()`; counts ignore the search on purpose (totals).
- `mp_articles_page()` folding (İ/I/ı/i, accents), paging and the past-end clamp.
- `mp_articles_set_category()`: leaf check, groups without attributes skipped, answers dropped on a changed category (SET order).
- Answers dialog: every section posts (a closed `<details>` still submits); Save keeps a partly answered form and the card shows what is still needed.
- Handlers: CSRF with `hash_equals()`, manager and e-commerce access, the account read from the request; accounts are site-wide, no per-user access exists. Ids are cleaned with `mp_matches_ids()` and every map row is read by `account_id`.
- The card's picture: the group's, else its first live product's `image_name`.
