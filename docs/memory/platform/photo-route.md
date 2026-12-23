---
name: photo-route
description: The server's free photo searches go through the Kodpen API (photo_route.php): what a call sends, its own installation id, what each answer does, when Openverse is asked itself
module: photo_route
---

## Why is Openverse not asked itself?
- Without a key it gives ten searches a day for one IP address, shared by every site of a server, and a key cannot ship in the software. Owner (2026-12-22): decisions made, product part 285.

## Which searches go through it?
- With `chooser` `assistant`, for software that picks a photo itself: a "Describe it" run, both `find_photos`, Claude's canvas-photos route, `GET /workspace/canvas/photos`. All come through `ws_canvas_photo_search('openverse', …)` (`ws_canvas_photo_openverse_search()`).
- A photo read again by its id to be placed: `ws_canvas_photo_find('openverse', …)`, when its id names its source (`photo-route-copied-photos.md`).
- With `chooser` `person`, the Artifact Canvas's Photos mode (`ui/image-editor-openverse.md`): the browser asks the site. Such a page may hold more than 20 photos and `link` ones.
- Not Unsplash with a site's own key: it is searched as before.

## What does a call send?
- `POST pg_vendor_api_url('/photos/search')` with `q` (cut to 200 letters), `chooser`, `page`; `POST …/photos/use` with `source`, `id`. A POST, so the words stand in no address.
- `X-Pinegrap-Install`, `User-Agent: Pinegrap/<version>`. Never the site's name, `X-Pinegrap-Env`, a licence key, a person or a cookie; so not `pg_vendor_api_request()`, which adds the first two.
- The id is photo search's own: `photos_id` in `data/problem_report.json`, made at the first search, apart from the report's and feedback's (`problem-report-send.md`, `send-feedback.md`).
- The Privacy centre lists it: "Pinegrap photo search", no personal data (`pg_photo_route_transfer()`).

## What does each answer do?
- `pg_photo_route_answer()`: 200 `ok`. 404 `photo_not_found` `missing`. 429 `busy`. 503, any other 404 and no answer `away`. The rest `down`: the search ends, no source is asked. A 400, 413 or 422 is the software's own fault and is written to the Site Log once a request.
- `away` alone lets the server ask Openverse itself, keyless. `busy` never does: the wait asked for would be passed by.
- The wait is kept (`photos_busy_until`, `photos_away_until`), at most an hour whatever Retry-After says, five minutes when there is none to read; until it ends no call is made. A wait of five seconds or less is waited out once.

## What is told when no photo can be searched for?
- `busy` and `down` are the `error` of `ws_canvas_photo_search()`, a wait still held included. A "Describe it" run gets it as `stopped` (`designer/site-photos-refused.md`), the assistants a sentence of its own: "Photos cannot be searched for now: … Tell the person so, not that none was found" (`ws_canvas_ai_photo_search_refusal()`). Words that find nothing have no `error`.
- The assistants' tools name the sources of the last answer (`sources`, kept as `photos_sources` in the state file), only those the site keeps photos of; before the first answer "Openverse and Pixabay" (`pg_photo_route_source_names()`: a new source gets its name there with its host). The API's descriptions are fixed texts that name both.

## Which photos of an answer are used?
- Those with `keep` `copy`, whatever their source (`ws_canvas_photo_api_record()`); a `link` photo is taken only for a person on the canvas. Their ids, hosts and credit: `photo-route-copied-photos.md`.
- An answer without photos never offers a next page: the phrase is searched by fewer words (`designer/site-photos-search.md`). The last page is 25; a page past it is empty.

## Tests?
- `tests/photo_route_test.php`: a stand-in transport and a state file of its own; no address is called.

Related: docs/memory/platform/photo-route-copied-photos.md, docs/memory/platform/vendor-api-client.md, docs/memory/workspace/agent-canvas-stock-photos.md
