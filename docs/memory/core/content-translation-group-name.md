---
name: content-translation-group-name
description: Which of a product group's two boxes each place prints (card, heading, tree, breadcrumb, Category chip); both are offered for translation, the same words as one row; a SKU never
module: translate
---

## Which box of a group does each place print?
- **Short Description, the name where that is empty** (`pg_product_store_name()`): the group's card, its heading, the browser title and `og:title` (after the group's own Title box).
- **Product Group Name, always**: the tree of groups, the breadcrumb of the list and of the product page, the "Category" chip above a list, the Browse pick list of the classic Catalog page, and the category path of the product feeds (never translated).
- A shop that filled both has a short name for the tree and a longer line for the card. The two are not taken for one: a place keeps its box and prints that box's translation (#22041).

## What is offered for translation?
- Both boxes, each as its own place: `translation_uses.field` is `name` or `short_description` (`pg_tr_catalog_owner_segments()`). The name is offered whatever the Short Description holds.
- The same words in both boxes give one row, under `short_description`; its translation shows in every place, since pages swap texts by their words.
- A product's `name` is its stock code (SKU) and is never offered.
- Until #22033 a group's name was not read at all, so it stood in the site's language on every translated page and nowhere on the Translations screen.

## Why do some places call `pg_tr_data_text()` on the name?
- A text is swapped only where it stands alone. The "Category: …" chip and the indented options of the Browse pick list join the name to other characters, so they translate it before joining. A new place that joins the name does the same. In the panel the call returns the text unchanged.

## Does the shop's search find a group by its translated name?
- Yes, `name` counts as a title there, as `short_description` does (`pg_tr_search_catalog_part()`).

## When do groups made earlier get theirs?
- With no migration step: at the next "Update translations" of the site, at "Scan for new texts" of "Products, product groups and offers", or when the group is saved with "Translate on save" on ([[content-translation-owner-save-jobs]]). Until then, and until it is translated, the name shows as typed. Translations of the Short Description stay.

## What does it cost a page?
- No query: the scan reads one more column in the query it already makes, and a page reads the one map of its language.

Related: docs/memory/core/content-translation-uses.md, docs/memory/core/content-translation-overview.md
