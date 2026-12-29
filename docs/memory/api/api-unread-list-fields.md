---
name: api-unread-list-fields
description: A field the site API does not read inside an item of a list is named in the answer (warnings, or the item's message) and the call goes on; the 'of' map decides, 'more_fields' passes a list over
---

## What happens to a field nobody reads inside a list item?
- The call goes on and the answer names it (#19204, PR #19523). Before, `price` on a line of `POST /orders` was dropped without a word and the sale was made at the catalogue price with a 201.
- Architect (2026-12-24): named, not refused, since a 422 would stop clients that send such keys today and work. At the top of the body it stays 422 `unknown_field` (`api-field-errors.md`).

## Where does the answer say it?
- A line in `warnings` ("Not read, as the items of the list take no such field: items[0].price."), after the warnings the answer has.
- A batch whose answer holds a row with `index` for each item, under the list's own name (`POST /products/inventory`, `POST /products/prices`), says it in the row's `message`, after the message the row has; in a rehearsal the rows are inside `detail`.
- A flow's `warnings` are objects, so its handlers put in a row of code `unread_field` themselves (`ws_api_flow_answer_unread()`).
- At most five names, each cut to 40 characters, anything but letters, digits, space, `_ . -` written `?`; the rest are counted. Values are never repeated.

- The OpenAPI document declares `warnings` in one place, `api_openapi_with_warnings()` in `openapi.php`: every write with such a list and every update (PR #23519), in an `allOf` beside the answer's object. A route names `warnings` itself only when its handler gives some (#23512).

## Which lists does it cover?
- Every list parameter whose `of` is a field map, lists of objects inside its items too. One rule, `api_unread_fields()` in `includes/api/router.php`, called by `api_validate_input()`; `api_send()` adds the note to a success before the MCP hook and the Idempotency-Key's record. A new endpoint needs nothing.
- So an `of` map must name every field the handler reads. Where it cannot, since the fields depend on the item's `op`, the parameter carries `'more_fields' => true` and is passed over: `POST /design/pages/{id}/proposals`, the canvas edits, `changes` where a flow draft's `data` is read.
- A plain `object` field, a list without an `of` map (a flow's `variables`) and object parameters are not looked into.

## Which endpoints refuse such a field themselves?
- ERP document lines, stock counts and minimums, offers, cart quotes, product attribute options, drawings, office paragraphs, agent report windows and `POST /batch` entries: 422 as before. A refusal carries no note.

## Where is it tested?
- `tests/api_unread_fields_test.php`; the declaration by a walk of all routes in `tests/api_answer_sent_back_test.php`.
