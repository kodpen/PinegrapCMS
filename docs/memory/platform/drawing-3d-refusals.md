---
name: drawing-3d-refusals
description: The 3D drawing client's day numbers and refusals: the licence's number and the site's share, the sentence that says which ran out, a call refused for its form (422), an example's picture address
module: drawing_3d
---

## Whose number of the day is used up?
- `daily` holds the licence's `used`/`most` and this site's `site_used`/`site_most` (absent from an older answer: nothing is shown). A 429 with `reason` `daily_site_drawings_used` is the site's share, any other the licence's; the result's `body->reason` says it for a held order too.
- `pg_drawing_3d_used_by($state, $group, $now)` answers `licence` (also when both are), `site` or ''. `pg_drawing_3d_used_text($by, $time)` is the one place of the sentence: the canvas and Connections.

## What of a call refused for its form?
- 400, 409, 413 and 422 (no site mark) are `down` with a `fault`, never `away`: the status and code go to the Site Log, the same one once a day (`fault`, `fault_at` of the state), never the key or the mark.
- No code of a 422 is compared. Connections says "the last try was refused: 422 …" beside "Check again" (`refused` of the state, the last status question's), until an answer comes.
- Why 422 matters: `GET /3d/status` and an order answer it without `X-Pinegrap-Install`, which the client did not send before #20606.

## When is a drawing taken away?
- Any 200 or 202 to `/delete` is a yes, whatever its body says (`stops`), so a failed drawing is sent once more; `gone` and `stopping` are the settled words.

## Where does an example's picture come from?
- `_thing()` makes a thing's address from its name; an example's comes from the catalogue's `picture`, taken only as `<base path>/3d/examples/<name>.webp` (`pg_drawing_3d_example_file()`): never another host, a query or `..`. No redirect is followed.

## What did the platform's side confirm on 2026-12-30?
- No site mark: 422 with `code` `validation_failed` and `errors[0]` = {`field`: `X-Pinegrap-Install`, `code`: `required`}; a malformed mark gives `invalid` there.
- `POST /3d/drawings/{id}/delete` answers in `state`: a queued drawing 200 `stopped`, one being drawn 202 `stopping`, an ended or stopped one 200 `gone`. An unknown id: 404 `drawing_not_found`.

Tests: `tests/drawing_3d_test.php`, `tests/drawing_3d_page_test.php`.

Related: docs/memory/platform/drawing-3d-client.md, docs/memory/ui/connections-drawing-3d-page.md
