---
name: canvas-3d-drawings-steps
description: TH1-TH3 of plans/canvas-3d-drawings.md: the client of the /3d address with its stand-in for sandboxes, the 3D drawings page on Connections, a drawing as a picture layer that waits and is replaced
---

## What does TH1 build?
- `includes/fn/drawing_3d.php`, after `photo_route.php`: `pg_drawing_3d_order()`, `_read()`, `_file()`, `_stop()`, `_catalogue()`, `_thing()`, `_status()`; pure `_answer()` (result, wait, body, fault), `_id()`; `_offered()`, `_transfer()`. Each takes the `$context` used there (now, path, url, version, transport, sleep, log).
- Times: 4 seconds to connect, `wait` + 8 for a call, 60 for a file. Caps: an answer 256 KB, the catalogue 1 MB, a file 20 MB.
- On a screen only the Privacy centre's row. The general job gets the status part (`-rules.md`).
- The stand-in for sandboxes, `tools/drawing_3d_stand_in.php`: a small HTTPS server in PHP (`stream_socket_server('ssl://…')`, as `PG_VENDOR_API_URL` takes https alone). It makes its certificate and prints the two lines for `data/config.php` (`PG_VENDOR_API_URL`, `CURL_CA_BUNDLE`).
- It answers from `answers.json` and draws with GD: each thing a block in its colour with its id, so a person sees which recipe it was. Options: slow, away, off, used up, a refusal.
- Tests red first: every answer and refusal of `answers.json`, a body's id, a held address not asked, a cut call sent again with the same id, a file with other bytes refused, a call that names neither site nor person. The JSON file moves to `tests/fixtures/drawing_3d/` in this step.

## What does TH2 build?
- A row "3D drawings" in the group AI of Connections (`pg_connections_registry()`, key `drawing_3d`) with its page (`connections.php?service=drawing_3d`), cards by `ui/connections-service-page-layout.md`, gate as Pinegrap AI's row.
- "Status": a state pill, one sentence, a quiet button "Check again" with the time of the last answer. On: "3D drawings are on for this site." On, nobody draws: "On, but drawings cannot be made at the moment." Off: "Switched off for this site." Not included: "This site's licence does not include 3D drawings." No licence: a link to the licence field.
- "Today": Drafts, Drawings, Turning objects and loops, each "12 of 100" with the thin bar and tones of `pg_ai_quota_card_html()`; under them "Starts again at 03:00. Shared by every site of this licence." The open page asks anew when the kept answer is older than ten minutes.
- "Where it is used": the switch row "Offer 3D drawings on this site" (pattern "Settings pane" of Design examples; `enabled` of a `connect_apps` row made when it is first turned off; none on a demo site), then links to the Artifact Canvas, the assistants, the API.
- `pg_connections_count()` and its tests rise by one; country and what it receives as Pinegrap AI's.
- Screen check: each state at 1440 and 390 px, light and dark.

## What does TH3 build?
- The layer of `-layer.md`: the editor part `pg_image_editor_drawing3d.js` (`pg_image_editor_parts()`, `pg_js_bundles()`, its strings function), `pg_drawing_3d_settle()` (`includes/fn/drawing_3d_layer.php`), and beside `free_photo`, gated as it is, the actions `drawing3d_order` (a scene, or a scene and a change), `drawing3d_read`, `drawing3d_picture` (the bytes).
- The picture's panel gets the part "3D drawing" on top: a state line ("Draft", "Drawing in full size…", "Full size"), after a refusal its sentence with the fold "Details", after a failure the button "Draw again". What can be changed there comes with TH9.
- No way to add a drawing yet: the step is tried with a prepared document and the stand-in.
- Tests: the model in Node (field kept and dropped, the full size in the draft's place in one undo step, the 300 KB), the settle over scenes, both known-field lists, a Save that waits and one that gives up.
- Screen check: the panel's states, the faded layer, the row in the layers list, 1440 and 390 px.

Related: docs/memory/plans/canvas-3d-drawings-rules.md, docs/memory/plans/canvas-3d-drawings-layer.md, docs/memory/ui/connections-service-page-layout.md
