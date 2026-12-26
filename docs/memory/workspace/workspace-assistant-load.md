---
name: workspace-assistant-load
description: What loads the assistant's tools and kinds of change (ai_tool_files.php, ai_kind_files.php, canvas_files.php), what bootstrap.php keeps of the assistant, how a new file is added, what the split saved
---

## Which of the assistant's files does the Workspace's bootstrap.php load?
- `ai.php` itself with what every screen asks of it: is Pinegrap AI on, who may ask it, the queue, a waiting request (about 180 functions outside the assistant call it, so it stays). With it `ai_list.php`: the small looks other files ask, such as `ws_ai_bk_import_waiting()`.
- Not the 75 files that carry out its work: tools, kinds of change, prompts' parts, canvas drawing, the digest. A Site API call, its routes built, compiles 1,201 files where it compiled 1,262 (the routes load some of them).

## How does a caller get them?
- `ai_kind_files.php`: the kinds of `ws_change_types()` in files of their own. Whoever reads the catalogue, checks, shows or writes a change requires it (`changes.php`, `change_names.php`, `bulk.php` …).
- `ai_tool_files.php`: what a run of an assistant needs, the kinds included: `ws_ai_step()`, Claude's and the model assistants' runs, the designer's assistant.
- `canvas_files.php`: the canvas routes alone (`api_canvas.php`). `canvas_photos.php` ends the request without an API, panel or init constant, so nothing else asks for this list.
- One file for one function: the file itself.
- The `require_once` stands before the first use, in the same block, never at the top of a file `bootstrap.php` loads: there it would be in every request again.

## Why never function_exists()?
- It says no while the file is only not loaded yet: the kind, the tool or the pass is left out in silence. `ws_ai_tool_names()` and `ws_change_types()` would answer with a shorter list, and a card of a missing kind reads as unknown.

## How is a new file added?
- A kind: one line in `ai_kind_files.php`. A tool: one line in `ai_tool_files.php`. Not in `ai.php` or `bootstrap.php`.
- `tests/workspace_assistant_load_test.php` names each function that uses one of these files and does not load it first, and fails when one is back in the general load. It reads calls, constants, `function_exists('…')` guards, names given as strings and `call_user_func('ws_…_' . $x)`; a name put together in a variable first is not seen.
- A test that calls such a function requires the list at its top: run alone it has only what `bootstrap.php` loads.

## What did it save?
- At CI's path, no OPcache, MB of peak, before and after: Site API call 160.5 → 153.4 on PHP 8.3, 168.7 → 161.7 on 7.1; `bootstrap.php` 51.8 → 45.0 on 8.3. A visitor's page, a panel screen and the general job with nothing due do not load the module: the same as before.
- `changes.php` and its files (2.5 MB) stay in the general load: cards, channels and the API read them.

Related: docs/memory/workspace/workspace-parts.md, docs/memory/platform/request-memory-limit.md, docs/memory/workspace/workspace-part-job.md
