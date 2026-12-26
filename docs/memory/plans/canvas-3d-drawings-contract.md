---
name: canvas-3d-drawings-contract
description: Plan canvas-3d-drawings: the calls of the Kodpen API's /3d address as a site sends them: the key, what is ordered (draft, final, turn, loop), what an id does, every refusal
---

## Which calls are there?
- On the vendor API's base (`pg_vendor_api_url('/3d/…')`, `platform/vendor-api-client.md`). Headers: `Authorization: Bearer <licence key>`, `User-Agent: Pinegrap/<version>`, and with a body `Content-Type: application/json`. A site mark goes with every call, its field still open (`-platform.md`). No `X-Pinegrap-Site`, no cookie, nothing about who asks.
- `GET /3d/status`: `enabled` (this licence may draw; false for a licence without 3D, never a 403 here), `available` (somebody draws now), `version`, `daily` {draft, final, long: each {used, most}}, `resets_at`.
- `GET /3d/catalogue`: what an assistant reads and a person picks from, about 90 KB, with an ETag (`canvas-3d-drawings-answers.md`).
- `GET /3d/things/{name}.webp` (240 px, see-through, about 4 KB), `GET /3d/examples/{name}.webp`. The catalogue and these pictures count as no drawing and come also while nobody draws.
- `POST /3d/drawings/{id}?wait=0..10` orders a drawing and waits up to that many seconds for it; `GET` of the same address tells how far it is; `POST /3d/drawings/{id}/delete` stops one that runs and takes away one that has ended. Only GET and POST are used.
- `GET /3d/drawings/{id}/{file}`: a file of a finished one, at most 20 MB. A drawing is kept 24 hours.

## What is ordered?
- The body: `kind`, `scene` (the recipe, an object) and, to change an earlier recipe, `change` beside it (only what changes); then the fields of the kind. At most 60,000 bytes; an unknown field is refused.
- `draft`: a picture to look at, long side 960 px, 1 to 2 seconds.
- `final`: the full size, 5 to 6 seconds.
- `turn`: a thing drawn from all sides, to be turned with the mouse, and a GLB file; about half a minute. Fields: `only` (the id of one item), `frames` 8 to 72 (36 without it), `side` 160 to 1024, the pixels of one view (512), `height`, how far above the horizon it is seen from in degrees (12), `shadow`, `cm`, the thing's real height for the GLB.
- `loop`: a few seconds that repeat without a jump; 2 to 4 minutes. `only`, `seconds` 0.5 to 12 (4), `fps` 8 to 30 (24), together at most 144 pictures, `side` 160 to 1920, `height`, `shadow`, `clear` (without the ground).
- A `turn` and a `loop` count as `long`. Many orders at once are drawn one after another: measured, 10 finals in 46 seconds, 20 drafts in 21.

## What does an id do?
- The site makes it: 8 to 40 small letters, digits and `-`. The same id with the same bytes is the same drawing however often it is sent, and counts once; with other bytes it is refused. A drawing that ends `refused` or `failed` is given back to the day's number.
- A `failed` or `stopped` drawing keeps its id until it is taken away; sent again after it, it is drawn anew.

## Which refusals are there?
- All as `application/problem+json` with a `code`. `pg_vendor_api_problem()` gives status and code alone: `reason` is read beside it, `Retry-After` by `pg_problem_report_retry_after()`, which says a day where the header is missing. A fault in a recipe is no refusal: that drawing ends as `refused` (`canvas-3d-drawings-answers.md`).
- 400, 413: the call is built wrong, a fault of the software.
- 403 `drawing_off`: no licence, or one without 3D drawings.
- 404 `not_found`: no drawing with this id, or one older than a day. A 404 of the status or of an order: the address is not there (a test server, an older API).
- 409 `id_taken`: the id with other bytes.
- 429 `quota_exceeded`, `reason` `daily_drawings_used`: `Retry-After` runs to the next day. 429 `busy` and `group_busy`: too many are waiting, `Retry-After` is some seconds.
- 503 `drawing_away`, `Retry-After: 60`: nobody draws now. A drawing ordered before is not lost, it is drawn later.

Related: docs/memory/plans/canvas-3d-drawings.md, docs/memory/plans/canvas-3d-drawings-answers.md, docs/memory/platform/vendor-api-client.md
