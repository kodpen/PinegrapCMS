---
name: api-3d-draft-day-number
description: The day's number of 3D drafts over the API: how many are left (left_today), the refusal at the limit with its number and moment, the Site Log line that names the application
module: drawing_3d
---

## How many 3D drafts are left today? (`left_today`, `includes/api/resources/file_drawings_3d.php`)
- `POST /files/drawings/3d-drafts` and `GET …/{id}` answer `left_today` (#21299), from what the site keeps; the drawing service is not asked for it (`api_file_drawing_3d_left()`).
- The smaller of the licence's rest (`used`/`most`) and the site's (`site_used`/`site_most`) in the kept state, less the drafts finished on this site since the service told them (`asked`), and no more than what is left of the applications' share (`platform/drawing-3d-applications-share.md`).
- Why the drafts are taken off: the service tells its numbers with the status alone, asked about once a day; without it the number stood still however many drafts were made.
- They are counted from the kept `{id}.json` files (kind `draft`, with a result, written after `asked`), so an assistant's draft counts too. A draft still being drawn is not counted; one ordered again after `asked` counts once more. What another site of the licence drew since is not known.
- `null`: no number was ever told, or it is of a day that has ended (`resets_at` past or unknown). 0 while a refusal of the service holds (`used_until`).

## What does the refusal at the day's limit say?
- 429 `quota_exceeded` with, beside the sentence, `limit` (the licence's number, or the site's or the applications' share when that ran out; left out when never told) and `resets_at` (UTC, with its zone); `Retry-After` is the same moment in seconds.
- The sentence is `pg_drawing_3d_used_text()` with the moment in UTC: a clock time of the site told a caller in another zone nothing.
- Further fields of an error go through the last parameter of `api_fail()` (`$more`).

## Which drafts leave a Site Log line?
- "A 3D draft was drawn through the API by the application … (key …)." in the owner's name, as the API's other writes; the order done or still being drawn.
- None for a rehearsal, a refusal, a draft read again, or a recipe the service still has (one drawn in the last day, by whichever application or person).
- `{id}.logged` beside the kept drawing says it was told: a draft ordered again while it runs has no result to be known by. It is deleted with the drawing after two days.

Tests: `tests/api_drawing_3d_test.php`.

Related: docs/memory/api/api-3d-drawings.md, docs/memory/platform/drawing-3d-refusals.md
