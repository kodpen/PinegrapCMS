---
name: canvas-3d-drawings-platform
description: 3D drawings plan: what the owner and the platform side settled on 2026-12-24 after the plan was written: names by language, long drawings, status, licence, site mark, a key's share, instructions
---

## What did the owner settle? (2026-12-24, `workflow/decisions-made-product-338.md`)
- A thing's name is shown in the panel's own language, English where there is none. The software reads `names` by language code where the catalogue carries it, else today's `en` and `tr`.
- 3D drawing belongs to a Pinegrap Premium licence, for the connected assistant as for Pinegrap AI.
- TH5 and TH7 are each cut in two (`canvas-3d-drawings.md`).

## What did the platform side settle? (2026-12-24)
- A site mark: a random value the site makes once and keeps, sent on every call, derived from nothing (not the address, the key or the database).
- The day's numbers are a licence's, counted for each site too. A limit for an API key is the software's.
- Only GET and POST: an order is `POST /3d/drawings/{id}`, taking away `POST /3d/drawings/{id}/delete`. `GET /3d/status` answers a licence without 3D with `enabled` false; every other call 403 `drawing_off`.
- The kept answers (`canvas-3d-drawings/answers.json`) are the drawing service's version 0.4.2.
- Nothing about 3D goes into Pinegrap AI's general instruction at the Console. When and in which order `read_3d_guide` and `draw_3d` are used stands in the tools' descriptions and in the site's own instruction, sent only while 3D is offered: the guide first, then a draft, a correction by `notes` and the look, last the full size. No words in a drawing: text is a layer on the canvas.

## What do the rules gain? (architect, 2026-12-24)
- A `turn` or a `loop` (half a minute to four minutes) is never waited for inside a request: the order goes with `wait=0`, the browser asks every three seconds, every ten after a minute, and shows the waiting state of TH3 meanwhile. An assistant's tool answers at once that it is being drawn and names the drawing.
- The status is asked once a day by the general job and on demand (`canvas-3d-drawings-rules.md`), never hourly: a licence changes seldom, and a 403 turns the offer off at once.
- An API key orders at most 30 drawings a minute, and all applications together take of the licence's day no more than a share (two keys at a half each would leave the people nothing): half without a setting, one figure on Connections beside the day's numbers, kept in the feature's `config_text` row and counted in `state.json`. Past it the key reads 429 `quota_exceeded` with the software's own reason, and people in the panel still draw.
- TH1 makes and keeps the site mark in a `config_text` row (the cache folder can be emptied) and has one place in the client where it is put on a call.

## What is open?
- The site mark's field name and its form: the platform side says them. Until then the mark is made and kept, not sent; no step guesses a name. The architect writes it here and tells the coordinators.
- `names` by language in the catalogue: asked of the platform side.

Related: docs/memory/plans/canvas-3d-drawings.md, docs/memory/plans/canvas-3d-drawings-contract.md, docs/memory/plans/canvas-3d-drawings-rules.md
