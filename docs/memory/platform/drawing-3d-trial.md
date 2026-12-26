---
name: drawing-3d-trial
description: tools/drawing_3d_trial.php, which asks Pinegrap AI for twelve 3D drawings on a real site and writes a page of pictures and a table: its limits, what it leaves, how it is tried against stand-ins
---

# The trial of the 3D drawings (tools/drawing_3d_trial.php)

## How is the trial made with no shell on the site?
- By hand in the Artifact Canvas, from `tools/drawing_3d_trial_list.md` (Turkish and English, the limits, the steps); what came goes into `tools/drawing_3d_trial_results.md`.
- The words stand in `tools/drawing_3d_trial_requests.json` alone; `--list` prints the list, and a test compares it.
- `/clear` before each request: the Assistant tab keeps one talk over all canvases, so an earlier request reaches the model with the next.
- "Check again" on the 3D drawings page first: a site that has not asked offers no 3D tool, and the answer says so.

## How is the tool run?
- On the server of a site whose licence has 3D drawings and whose Pinegrap AI is on: `php tools/drawing_3d_trial.php --folder=<a folder outside the site>`; `--user=<username>` names the asker, `--site=<path>` another `pinegrap/`. `tools/` is not in the release package: copy the file there or run it from a checkout.
- Exit 0: all twelve ended; 2: stopped; 1: not started. The folder gets `index.html`, `01.png` …, `state.json`. The same command goes on where it stopped; with everything ended it asks nothing.

## What does it do?
- Twelve requests, one run each, by the site's own road: a talk line with an empty canvas's outline, `ws_talk_ask()`, `ws_ai_kick()`, the tools of `includes/workspace/canvas_ai_drawing3d.php`. No tool is copied.
- The full size of the placed drawing is ordered as the server orders it for a canvas (`pg_drawing_3d_order('final', …)`): with no browser open nothing else would.
- Each step is a child process: `WS_CANVAS_AI_DRAFTS` must be defined before the site's tools load, and a fatal error ends one request only.

## What are its limits?
- 36 drafts and 12 full sizes over all its runs, six drafts at most a request; every request still to come keeps one draft, so greedy early ones leave later ones two.
- It does not start when the day has fewer left than it may still need, and stops when the address or the model is away, the day is used up, or the model rests longer than two minutes.
- The site's own cron may take a waiting request while the model rests; that run draws under the site's six, not the trial's share.

## What does it leave on the site?
- Site Log lines, the day's counters, and for two days the notes of refused recipes in `data/cache/drawing_3d`. Talk, request, canvas and picture files go after each request; a run cut off is cleaned by the next one. What it could not delete it prints as "Left behind".
- No name of the asker, key or address reaches the page or the output.

## How is it tried without a licence?
- `php tools/drawing_3d_stand_in.php` is the address, `php tools/pinegrap_ai_stand_in.php` the model (`--wrong`, `--gives-up`, `--fails` with request numbers, `--drafts`, `--used-after`, `--away`). Each prints its lines for `data/config.php`; `WS_AI_ENDPOINT` can be defined there because `includes/workspace/ai.php` keeps an earlier value.
- Both serve HTTPS: `pg_curl_run()` takes no other. Symptom of plain http: "lists no model".
- A tool's answer reaches the model between `<<<tool answer>>>` markers; a stand-in strips them before reading JSON.
- Tests: `tests/drawing_3d_trial_test.php`.

Related: docs/memory/workspace/assistant-canvas-3d-drawings.md, docs/memory/platform/drawing-3d-client.md
