---
name: api-every-answer-walk
description: Every API route called on a filled sandbox and its answer held against its declaration (2026-12-29, #23489): how it is done again, what was mended, what is left
---

## How is every answer held against its declaration?
- `tools/check_api_answers.php` (`api-answer-check.md`) calls each GET route once with the first record. This walk goes further on a filled sandbox: an id that does not exist, `limit`, the last page, each filter and sort, `?fields=`, the document's own example bodies, the rehearsal (`X-Dry-Run`), a create, read, update, delete round, and the MCP tools beside the routes.
- The walker is a throwaway program: it reads `openapi.json`, takes ids from the lists for each path, and checks type, `nullable`, `enum` and undeclared fields down the whole answer. Call with an application key and with a device token: 8 routes answer 200 only to the token.
- Dump the database before the first write; the server's log is read for PHP warnings after each round.

## What was called on 2026-12-29?
- 424 GET routes in about 3,300 calls with each kind of key; the example bodies of 529 of the 727 write routes rehearsed (the sandbox had no record for the address of the other 198); 407 create routes, 137 of which made a record; 619 write routes with wrong bodies (6,257 calls); read-back rounds over 60 collections; a shop and a device session; 786 MCP tools (282 reads answer as their route).
- No 5xx and no PHP warning in any of them; every wrong body gave 422 with the field's name.

## What was mended? (tests/api_answer_declared_test.php)
- 42 routes answered 409, 413 or 423 without naming it in the document: `also_answers` in the route row. The test reads each handler and what it calls, so a new route that forgets one fails it.
- GET /workspace/tasks ignored `department_id` and `channel_id` outside the scope of their name; `refs` of an unknown type were dropped in silence (`workspace-task-list-create-api.md`).
- `?fields=` with no known name answered `[]` for a record (`api-fields-parameter.md`).
- A customer's `salutation`, `title` and `address.line_2` were written, not read back.
- Null where the document promised an object or a number: `last_fill` of a screen, `mail` of a personal plan, `cart_token_expires_at_unix`. A nested array in a schema is an object that is never null: one that may be null is a component of its own, `'Name?'`.
- GET /workspace/flows/{id}/variables answered a bare list where `{data, page}` is declared; no released version had the route, so the answer moved.
- `docs` and `id` of the error object were not declared.
- Example bodies that no site could accept (one letter as an e-mail address, the same account on both sides of a transfer, two forms of one choice at once): `api_openapi_example_said()` in `openapi_examples.php`.

## What is no fault, though a walker reports it?
- An example that names record 1 is refused where the site has no such record. 409 of a mail or a cancelled receipt, 400 `dry_run_unsupported`, deletes that go to the Recycle Bin, a paid order without `payment` when no till was given.

## What did the second half add? (2026-12-29, #23503)
- The sandbox was filled until about 160 more lists had rows; all but a few of the 727 writes were called. No 5xx, no PHP warning.
- Mended: a page copy in a release bundle asked for a signed-in panel; creates that hand back an existing record declare 200 too; nullable canvas, lead and option parts; two rehearsals of Claude's picture and page design that said yes where the call refuses.
- Found and left: #23512. A customer's private note stays write-only (`api-customers-hunt.md`).

## What was not reached?
- What needs an outside service (carrier labels, e-documents, native push, SMS sender, a real MCP server), a running agent job, or Claude itself.

Related: docs/memory/api/api-answer-check.md, docs/memory/api/api-openapi-declarations.md, docs/memory/api/api-change-rules.md
