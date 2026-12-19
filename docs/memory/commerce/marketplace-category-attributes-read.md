---
name: marketplace-category-attributes-read
description: marketplace_categories.attributes_read_timestamp (step 11.0.337): when a category's attributes were read, filled even when empty, and when it is reset
---

## What does the column hold?
- `marketplace_categories.attributes_read_timestamp INT UNSIGNED NOT NULL DEFAULT 0`: the unix time a category's attribute list was last read from the marketplace; 0 is never read. Type and name follow the table's `updated_timestamp`.
- Step 11.0.337 (`upgrade_2026_11_0_mp_category_attributes_read()`, `includes/migrations/2026.11.0.php`) adds it with `install_add_column()`; running sites start at 0 and nothing is deleted.

## Why?
- Owner (2026-12-19): add the column; a category that asks for nothing must not wait for answers. Before, an empty answer cached no `marketplace_category_attributes` row, so the category could not be told from one never read: its cards stayed "Attributes not read yet" under "Answers needed" while the job listed them and the Attributes dialog said "This category asks for nothing else", and the marketplace was asked again at every listing (#16659).

## When is it filled?
- `mp_category_attributes()` (`includes/api/outbound/listings.php`) writes it after every successful read, forced or not, even when the list is empty (`mp_category_attributes_mark_read()`). A failed read writes nothing, so the category stays unread and the listing is refused with the error.
- A connector without `category_attributes` writes nothing; such a category has no attribute rows to read.

## Who reads it?
- The cache check: `mp_category_attributes_cached()` answers from the cache when the category has attribute rows or a read time, so an empty category is not asked again.
- The Listings view: `mp_articles_definitions()` gives a read category with no rows an empty list (`mp_articles_definitions_group()`), so `mp_articles_state()` says `ready`, not `unread`, and it leaves "Answers needed".
- Before the upgrade adds the column, both read it behind `pg_schema_has()` and behave as before.
- No API or MCP tool shows the listing states; nothing else had to agree.

## When is it reset?
- The time belongs to the category, not to an article. An article moved to another category resets nothing: it takes the new category's time, and "Choose category" reads an unread one right then.
- A category-tree refresh (`mp_categories_refresh()`) keeps it, as it keeps the cached attribute rows; a category the tree no longer has is deleted with its time.
- A forced read (`$force = true`) writes the new time.

Related: docs/memory/commerce/marketplace-listings.md, docs/memory/commerce/marketplace-listing-view.md, docs/memory/commerce/marketplace-listing-view-hunt.md
