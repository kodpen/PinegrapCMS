---
name: product-pictures-card
description: One card gives many products their pictures (AP5): bulk operation "pictures", add or replace, a row left out, match_product_pictures pairs a folder's files with products by SKU, what is refused
module: product_parts
---

## What is it?
- A bulk change (`bulk.php`) of kind product, action update, operation `pictures`: `rows` a list of `{id or sku, images}`, `value` `add` (the default) or `replace`. The module is `includes/workspace/bulk_pictures.php`.
- At most 100 products a card (`WS_BULK_PICTURES_MAX`); a product holds as many pictures as a single change gives it. Up to five wrong rows are told in one refusal, each by its place.
- Kept as `values` (product => files), `had` (its pictures when the card was made) and `codes` (its SKU) in the change's `fields`. No schema change.

## What becomes of the pictures a product has?
- `add`: the new ones go after them, each name once; a placeholder tile (`product-placeholder-picture.md`) gives way. `replace`: they stand in place of them; the files stay in the File Manager.
- The card's title says which, and each row says it with the count: "2 pictures: a.jpg, b.jpg · added after the 3 it has", "… · in place of its placeholder".
- With `replace` a product whose pictures changed after the card was made keeps them, and the card names it.

## What does the card draw?
- Every row, since every row is approved: the first six, the rest behind "Show all N". A bulk card of another kind shows five examples.
- An x on a row ("Leave … out") takes the product out before Apply, for the person who may apply the card; the last row stays (dismiss the card). Not on a card of an assistant's job, whose deciders approve it as it stands.
- The x calls the action `ws_assist_change_edit` with the field `take_out`; the talk's card sends the decision `take_out:<product>`. Which product a row is comes from `ws_bulk_pictures_entries()`, laid over `ws_changes_map()` where a message and a talk read it.

## What happens at the write?
- Each row is checked and written as a single product change (`ws_change_check()`, `ws_change_write()`), 40 a slice, its place saved first (`workspace-bulk-step.md`).
- Only the row's own files are asked of the image picker: a picture the product has already may lie in a folder closed to the person.
- A deleted product counts as left as it was; a deleted file, or one the person may not use, keeps its whole row from being written. Both are named on the card with the reason.

## How are files paired with products?
- The read tool `match_product_pictures` (`ai_product_pictures.php`): `folder` by name or id (left out: the folders with pictures the person may use), `offset` for the next part. It proposes nothing.
- A file is a product's when its name starts with the Product ID / SKU. Both are folded as an upload stores a name (`pg_ascii_file_name()`): no Turkish or accented letters, a code in Cyrillic or Greek both as an upload spells it now (`zh-12`) and as files were stored before (`12`), case alike, a run of space, dot, dash or underscore the same.
- The longest SKU wins. It must end where a word ends: `SHIRT-10.jpg` and `SHIRT-1b.jpg` are not given to SHIRT-1 but named with it, for the person to decide.
- Two products whose SKUs fold alike (ŞAL-1, SAL-1) are told apart by the letters of the file name, else neither gets it.
- Order: the file named by the SKU alone first, then natural order (1, 2, 10, words).
- Named in the answer: files with no product, with several, with a name that goes on after the SKU, and products that have their pictures already.
- The folder "Product placeholders" is not offered: its files are named by SKU too.

## Tests?
- `tests/workspace_ai_product_pictures_test.php`, `tests/workspace_bulk_pictures_test.php`.

Related: docs/memory/workspace/workspace-product-reach-change.md, docs/memory/workspace/workspace-bulk-create.md, docs/memory/workspace/assistant-product-guide.md
