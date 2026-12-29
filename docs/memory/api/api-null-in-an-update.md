---
name: api-null-in-an-update
description: A null for a body field that is not nullable counts as not sent; an update (PATCH) names such fields in warnings, a create does not, and a nullable field is cleared by null
---

## What does null do in a body?
- A field declared `nullable`: null clears it, as `""` does (`api_validate_collect()` in `includes/api/router.php`).
- Any other field: null counts as not sent. A required one is refused (422 `required`), on a create the default holds, on an update the record keeps its value. `""` clears a text or a day that may be empty.

## How does the caller learn it?
- A line in `warnings` of the update's answer and of its rehearsal: "Not read, as null counts as not sent: due_date. To clear a field that may be empty, send \"\"." (PR #22893). Before, `PATCH /workspace/tasks/{id}` with `"due_date": null` answered 200 with the old day and empty warnings, although the read answers null for a task without one.
- Named, not refused, as an unread field of a list item is (`api-unread-list-fields.md`): a client that sends its whole record back works as before.
- `api_null_fields()` finds them on a route whose method is PATCH or that also accepts it; a field with a `default` is left out. `api_send()` adds the line after the handler's own; a flow's object warnings take it through `api_unread_take()`. The OpenAPI answer of every update says it and declares `warnings` (`api-unread-list-fields.md`).

## Tests?
- `tests/api_null_fields_test.php`; on a sandbox every field of 45 update routes was sent as null (2026-12-28): the 185 that kept their value were named, each field null clears was not.
