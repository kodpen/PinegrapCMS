---
name: content-translation-group-name
description: A product group with a name and no Short Description: its name is offered for translation in the short_description place; when groups made earlier get it; why a SKU is not offered
module: translate
---

## What is translated as a product group's name?
- What the shop shows (`pg_product_store_name()`): the Short Description, and the Product Group Name where that box is empty or holds only spaces. `pg_tr_catalog_owner_segments()` reads both boxes of a group and offers the one shown.
- With a Short Description the name is not offered: there it is often a stock code. The places that print the name itself (breadcrumb, menu of groups) are then not translated.
- A product without a Product Name shows its SKU, a code, and is never offered.
- Until #22033 only `short_description` was read, so a group with a name alone stayed in the site's language and stood nowhere on the Translations screen.

## Under which field does it stand?
- `translation_uses.field = 'short_description'`, also when the words come from the name: it is one place with one text. So a Short Description filled in later replaces the name as any changed text does (`prev_string_id` keeps the old wording beside it), and the shop's search on a translated page counts it as a title (`pg_tr_search_catalog_part()`).

## When do groups made earlier get theirs?
- With no migration step: at the next "Update translations" of the site, at "Scan for new texts" of "Products, product groups and offers", or when the group is saved with "Translate on save" on ([[content-translation-owner-save-jobs]]).

## What does it cost a page?
- Nothing: the page swaps texts by their words from the one map of the language, so no query is added for a group, and a site with one language reads nothing.

Related: docs/memory/core/content-translation-uses.md, docs/memory/core/content-translation-overview.md
