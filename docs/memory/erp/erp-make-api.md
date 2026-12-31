---
name: erp-make-api
description: Makes in the external API and MCP (/erp/makes: list, read, create, undo), erp.make.created and erp.make.cancelled, make_id in erp.stock.moves, and the assistant's kind erp_make
---

## Which routes are there?
- `includes/erp/api_makes.php`: `erp.makes.list`, `.get` (`erp:read`), `.create`, `.cancel` (`erp:write`, both with a dry run). The two sides are `used` and `made`, lists of `product_id` and `quantity`; in `makes.php` they are `out` and `in`.
- Every rule is that of `includes/erp/makes.php` (`erp-make-rules.md`): the handlers call `erp_make_check()`, `erp_make_save()`, `erp_make_undo()` and turn the refusal into an answer. Nothing is decided again here.

## What does a refusal answer?
- 422 `validation_failed` with the parameter (`used[1]`, `made`, `make_date`); 422 `period_locked` for a locked day; 409 `make_busy` while another make holds the lock; 409 `make_cancelled` for a second undo; 503 before the update; 500 for a refusal that names no field (a write that failed).
- The dry run of a create gives `cost_total`, `share_by` as it will be and `uncosted`, the used products without a cost.

## What do the stock moves carry?
- `kind` `make_out`, `make_in`, `make_undo` (also as the filter) and `make_id`, 0 for a document's move. An application that reads `kind` as a closed list meets the three values once the store keeps a make.

## Which events?
- `erp.make.created` and `erp.make.cancelled`, body of `erp_event_make()`; fields and samples in `webhook_payloads.php`. A test holds the sample's keys to the body's.

## How does an assistant enter one?
- Kind `erp_make` (`includes/workspace/change_erp_make.php`): create with `used` and `made` as texts `"88 x 1.5"`; update only undoes (`status` cancelled, `cancel_reason`). A line that is no product and quantity is refused, never guessed; a product named twice reaches the ERP's refusal (field mark `'each'` of `ws_change_value()`), and `"88 x 1,5"` in one text is one line.
- A person is asked every time (tier 3, `ask_always`, "asks" under a leave), also of an agent: it moves stock and cost and cannot be taken back, only undone by a second entry.
- The card shows each product by name, number and quantity (`ws_erp_make_show()`), and what the press does, after the materials without a cost.
- How many pieces the stock no longer held (`notice`), as the make's screen says it, and the orders that waited (`told`) are in the apply's `warnings` and on the card, by the reader's right to products and orders (`workspace/workspace-change-said-by-right.md`).
- The assistant reads makes with `read_module` kind `makes`; the kind has no tag, so `ws_ai_kind_finders()` names that way and `ws_ai_pk_seen()` notes each make read as `erp_make:<id>`. Without that note an undo was refused with "Do not guess ids" however often the makes were read (#23390).
- It is not offered while the ERP is off or its tables are missing. A Workspace request in the panel has not loaded the ERP, an API call has: `ws_erp_make_kinds()` probes the table itself and `ws_erp_make_load()` loads the ERP on use. A kind that asked `erp_make_ready()` drew no card in the panel.
- The card, its decision and the API's `record.name` call it `erp_make_number()` ("Make 12"), through `ws_change_record_name()`.

Tests: `tests/erp_makes_api_test.php`, `tests/workspace_change_erp_make_test.php`. Related: docs/memory/erp/erp-make-screens.md, docs/memory/erp/erp-api-seam.md
