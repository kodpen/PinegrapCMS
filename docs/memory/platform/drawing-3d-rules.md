---
name: drawing-3d-rules
description: What the software does with the /3d address of 3D drawings: when 3D is offered, how an id is made, waiting, each refusal's sentence, what is kept, who may draw, what leaves the site
---

## When is 3D drawing offered?
- `pg_drawing_3d_offered()`: the site has a licence key, its switch on Connections is on and the kept status says `enabled`. It asks nobody; every screen, tool list and route reads it.
- The status is asked by the general job (`job.php`), once a day, and when the 3D mode or the Connections page opens with a kept answer older than ten minutes ("Check again" at once). A 403 `drawing_off` turns the offer off at once.
- `available` false (nobody draws at the moment) takes no offer away: Connections shows it, an order is tried all the same and its answer is what is told.
- The key is read as `pg_push_broker_license_key()` reads it and sent as the licence check sends it (`pg_license_v1_options()`), so a canvas on a site without the Workspace has 3D too. A site without a key never calls.

## How is a drawing ordered and waited for?
- Its id is the first 32 letters of the SHA-256 of the body as sent. So a cut line, a second press or the same recipe elsewhere on the site is the same drawing, counted once.
- A `failed` or `stopped` one is taken away and sent once more, then told. A 404 for an ordered one: it is older than a day, sent again.
- No request holds the session while it waits. A browser asks with `wait=5` until the end; an assistant's tool waits 10 seconds twice, then answers that it is still being drawn. A `turn` or a `loop` is never waited for: `drawing-3d-settled.md`.
- A file is taken only when its size, its `sha256` and its first bytes fit the answer; else asked for once more, then told as a failure.

## What is told when nothing is drawn?
- `refused`: an assistant gets `reason` word for word, to mend its recipe; a person reads "This drawing cannot be made." with the reason under "Details".
- 403: the offers go; drawings already placed stay pictures.
- 429 `daily_drawings_used`: nothing is ordered before the time named: "Today's 3D drawings are used up. They start again at {time}."
- 429 `busy`, `group_busy`: a wait of 10 seconds or less is waited out once, a longer one told as the next line.
- 503 and no answer: "3D drawings cannot be made for now. Try again later." The address is left alone for the time named, a minute without one, an hour at most. A drawing already ordered is asked for again after it.
- 400, 413: the software's own fault, in the Site Log once a request, as `pg_photo_route_log()` does; the person reads the sentence above.

## What is kept, and where?
- `data/cache/drawing_3d/`: `state.json` (status, waits), `catalogue.json` with its ETag, `things/` and `examples/` (fetched when first shown), and for two days `{id}.json` and `{id}.jpg` of a drawing (state, places, look) for an assistant's next question. All of it can be fetched again.
- Nothing in the database: a drawing's recipe is in its canvas document (`ui/image-editor-drawing-3d.md`), its pixels a `files` row.

## Who may draw, and how much?
- Whoever may save the canvas it goes on. At most 30 orders a minute a person (`waf_rate_exceeded()`); an assistant's answer at most 6 drafts, and 3 drawings placed; an API key: `drawing-3d-settled.md`.
- The day's numbers are set at Kodpen for each licence and counted for each site too, never in the software; it shows them on Connections.

## What leaves the site?
- The recipe (names of things, places, colours), the licence key, the version and the site mark, which names nothing (`drawing-3d-settled.md`). Not the site's name, a person, a channel or the words of the design: `X-Pinegrap-Site` and `X-Pinegrap-Env` are not sent, so not `pg_vendor_api_request()`.
- The Privacy centre gets a row "Pinegrap 3D drawings", no personal data (`pg_drawing_3d_transfer()`, as `pg_photo_route_transfer()`).

Related: docs/memory/platform/drawing-3d-contract.md, docs/memory/ui/image-editor-drawing-3d.md, docs/memory/platform/photo-route.md
