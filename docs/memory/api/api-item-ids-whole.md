---
name: api-item-ids-whole
description: An id inside a batch item or a list of the site API is read whole or refused, never by the digits at its front ("500-BLK" is not product 500): the shared helper, the router's rule, what is left
---

## How is the product of a batch item read?
- `POST /products/prices` and `POST /products/inventory` read an item with the same helper, `api_inventory_item_target()` (`includes/api/resources/inventory.php`), so `id`, `sku` and `barcode` mean the same in both (PR #19698).
- An `id` or `sku` that starts like a number and is none (`"500-BLK"`, `501.9`, `"1e3"`, `"0500"`, `true`, a list, a number past the integer range) is `invalid` and nothing is written; blanks around it are taken (`" 500 "`). Before, the price batch cast the id: the price of product 500 or 501 was written and answered `ok` (#19203).
- Each item of both answers names `id`, `sku` and `barcode` (`api_inventory_item_codes()`). A product named twice in one batch is written twice, in order: the last price stays.

## What about a list of ids?
- A list parameter with `'of' => 'integer'` (`group_ids`, `product_ids`, `zone_ids`, `assignees`, ...) is checked by the router: an item its handler would cast to another number is 422 with the row code `items_not_integer` (`api_list_items_are_whole()`, `includes/api/router.php`). An item no number starts (`""`, `"abc"`, null) is still the handler's to pass over or refuse.
- Inside a list of objects the handler checks. Product attributes, a variant set's price rules and `payment_parts[].till_id` of `POST /orders` read their ids whole too.

## And in the Workspace?
- `refs[].id` of a task (`POST /workspace/tasks`, its update) and `id` of a proposed change are read whole or refused by name, and nothing of the call is written. Before, "500-BLK" linked record 500 to the task or proposed a change of it.
- `assignees` of a task an assistant's answer proposes: the proposal is kept, without the person whose id cannot be read, and says so. Before, "5-x" proposed person 5.
- Pinegrap AI's own proposed tasks (`ws_ai_drafts_input()`): a whole id or a person's tag, `<@user:5>`; anything else refuses the proposal by `assignees` (`workspace/assistant-new-records.md`).
- The rule is `pg_is_whole_number()` (`includes/fn/core.php`), which the router's list check asks too.

## What is left?
- Read clean: path parts and query parameters (the router's `int`), order lines, returns, cart quotes, offers, ERP lines, stock counts, form values, the marketplaces' orders and the CSV imports (they match a product by its code).

Related: docs/memory/api/api-developer-first-week-hunt.md, docs/memory/api/api-unread-list-fields.md
