---
name: photo-search-route
description: Plan (owner 2026-12-22): a site's free photo searches ask the Kodpen API's photos route, which holds the sources' keys; keyless Openverse only as the fallback; steps PH1-PH5
priority: 6
---

## What is it for?
- Owner (2026-12-22): `workflow/decisions-made-product-285.md`. Without a key Openverse gives one address 10 searches a day, so a site made from a description keeps sample pictures (`designer/site-photos-search.md`).
- The route is live. Its calls and answers: `plans/photo-search-route-contract.md`. What the software does with them: `plans/photo-search-route-rules.md`.

## What holds for every step?
- Read `designer/site-photos-search.md`, `site-photos.md` and `workspace/agent-canvas-stock-photos.md` first; a step corrects the lines of those files it makes stale.
- Nothing leaves the site but what part 285 lists. The call sends no `X-Pinegrap-Site`, no licence key and no cookie; a test of the built request proves it.
- No key is typed and no screen asks for one. No schema: the installation id and the hold-back times live in the state file Send feedback uses (`pg_problem_report_state_path()`, `platform/send-feedback.md`), each under a key of its own.
- The tests use a stand-in; no test asks the route or a photo source. A test address comes from `PG_VENDOR_API_URL`, as for the licence check.
- A photo already on a page or a canvas is never changed by this plan.
- The server's side is not this repository's: a fault or a missing field of the route goes to the architect, never around it in the software.

## The steps (claim as `[plan:photo-search-route] PH1 — …`)
One after another: every step changes `includes/workspace/canvas_photos.php` or the files around it.

- PH1 (M) The route's client and the search through it: a new module `includes/fn/photo_route.php` (the request, the installation id, the answer read into the site's photo shape, the hold-back), `ws_canvas_photo_search()` asks it first, the fallback and the waits of the rules file. Only photos the site can already use (`source` `openverse`, `keep` `copy`) are taken from an answer. Tests of the request, each answer and each wait, red first.
- PH2 (M) after PH1: any source whose photo is copied: ids as source and id together, the preview from `thumb`, `use`, the hosts, the credit line by the answer's names, `credit_required`, the alternative text, a photo read again the way it was found. A `link` photo is still left out. Tests of each, red first.
- PH3 (S) after PH2: the words: the tools' texts name the sources, the last single word of `ws_canvas_photo_queries()`, an empty answer with more to come, the last page, and what a person reads when no free photo can be searched for now (`Fixes #17736`). Screen check: the run's last line in the Studio.
- PH4 (M) after PH3: the Artifact Canvas's Photos mode asks through the site (`chooser` `person`) instead of Openverse from the browser: up to 40 photos a page in the order they come, a `link` photo shown from its own address with its credit, "Made using Openverse" under the results. Screen check: the Photos mode on a blank canvas and an opened photo, 1440 and 390 px, dark, a search that finds nothing, the route held back.
- PH5 (S) after all: close-out, by the architect: the photo files of `designer/`, `ui/` and `workspace/` corrected, the plan's three files deleted.

## What is not in it?
- Choosing or ordering the sources in the software (`decisions-made-product-285.md`).
- A site's own Unsplash key, its page and the searches made with it: they stay.
- A picture drawn by Pinegrap AI, and the Unsplash dialog of the rich text editor.

Related: docs/memory/plans/photo-search-route-contract.md, docs/memory/plans/photo-search-route-rules.md, docs/memory/workflow/decisions-made-product-285.md
