---
name: drawing-3d-client
description: The client of the Kodpen API's 3D drawing address (drawing_3d.php): what a call sends, its functions and results, what is kept in data/cache/drawing_3d, when 3D is offered, the stand-in for sandboxes
module: drawing_3d
---

## What is it?
- The one place that calls `/3d`: `includes/fn/drawing_3d.php`. Nothing draws with it by itself.
- Not `pg_vendor_api_request()`, which names the site: a call carries the licence key (`Authorization: Bearer`), the site mark (`X-Pinegrap-Install`), `User-Agent: Pinegrap/<version>` and an order's recipe.

## When is 3D offered?
- `pg_drawing_3d_offered()`: a licence key, no demo site, the kept status says `enabled`, and the `connect_apps` row `drawing_3d` is not `enabled` 0 (no row: on). It asks nobody. While it says no, every function answers `off` and asks nothing.
- `pg_drawing_3d_status($age)` asks anew past `$age` seconds; 0 is "Check again" and goes past a kept wait. `pg_drawing_3d_daily()` is the general job's part `drawing_3d`: once a day, answered or not, and it deletes what is old.
- A 403 `drawing_off` of any call turns `enabled` off; the next day's status can turn it on. A state kept for another licence key counts as none (a short sum of the key tells it).

## Which functions does a caller use?
- `pg_drawing_3d_order($kind, $scene, $more, $wait, $context)`, `_read($id, $wait, $context)`, `_stop($id, $context)`, `_file($id, $file, $context)` (an entry of `result->files`), `_catalogue($context)`, `_thing($name, 'things'|'examples', $context)`, `_kept($id, $context)` (asks nobody).
- Each answers `result`, `wait`, `body` (objects), `fault`; an order and a read `id`, a file and a thing `bytes`.
- `result`: `running`, `done`, `refused` (`body->reason`), `failed`, `stopped`, `ok`, `off`, `missing`, `used` (the day's number), `busy`, `away`, `down`.
- `$scene` and `change` are JSON text or objects decoded without `true`: an array is taken for no recipe, as an empty `{}` would go out as `[]`.
- A caller that waits calls `session_write_close()` first; the client does not. A turn or a loop always goes with `wait=0`.

## What does it settle by itself?
- A call cut off after it went out is sent once more with the same id. A busy wait of 10 seconds or less is waited out once, never for a turn or a loop.
- `failed` or `stopped`: taken away and sent once more, then told; any 200 or 202 to `/delete` is a yes. `missing` (404 `drawing_not_found` or `not_found`) with the order still kept: sent again, and so is one whose picture is asked for after the address let it go (`pg_drawing_3d_picture()`). After `_stop()` nothing is kept, so a question does not draw it anew.
- Waits: `away_until` (no answer, a 404 of the address) holds every call; `draw_until` (503 `drawing_away`) holds orders and reads, not the catalogue; `used_until` holds only the number that is used up (draft, final or long) and never one the address took before, which is asked for instead; `busy_until` holds orders.

## What is kept?
- `data/cache/drawing_3d/`: `state.json` (under `state.lock`), `catalogue.json` (a day, then its ETag), `things/`, `examples/` (30 days), `{id}.json`, `{id}.jpg`, `{id}-loop` and `{id}-still` (two days).
- The site mark: 32 random hex in the `config_text` row `drawing_3d` (JSON, field `site`; other settings of the feature go beside it). Made at the first call, sent with every one (`pg_drawing_3d_options()`); a site that cannot keep one calls nothing. The Privacy centre names it.

## How is it tried without the address?
- `php tools/drawing_3d_stand_in.php` on 127.0.0.1 prints the two `data/config.php` lines; `--slow=<seconds>`, `--away`, `--off`, `--used`, `--site-used`, `--used-after=<drafts>`, `--refuse`. It takes any well-formed licence key and mark, and answers 422 without the mark. A running turn or loop tells `step`; a loop plays where ffmpeg is, else a stub. One call at a time.
- `tests/drawing_3d_test.php` uses its answers without a socket; answers: `tests/fixtures/drawing_3d/answers.json` (its `about` names those not recorded).

Related: docs/memory/platform/drawing-3d-refusals.md, docs/memory/ui/image-editor-drawing-3d-turning.md, docs/memory/platform/vendor-api-client.md, docs/memory/platform/drawing-3d-rules.md
