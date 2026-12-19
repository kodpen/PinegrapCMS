---
name: workspace-flows-assist-translations-undo
description: Undo of an assistant job's translation change puts each text back with the engine that wrote it (Google keeps its -x-mtfrom- mark); from_engines in the change's fields JSON
---

## What does Undo of a translation change write back?
Each text it replaced, with the engine that wrote it, status `machine`. A text Google wrote, changed by a job and undone, comes back as `google`, so the page keeps the `-x-mtfrom-` mark the Cloud terms ask for. A text the assistant wrote stays `assistant`; a text that had none loses the one written.

## Where is the engine kept?
In the change's own field, in the existing `ws_ai_changes.fields` JSON: `from_engines` (string id => engine) beside `from` / `to`. No schema change. `ws_changes_input()` fills it from the record's `__tr_engines:<code>` (`ws_assist_tr_record()` reads `translations.engine`) with `ws_assist_tr_from_engines()`: only texts the change alters that had a translation, only names of `[a-z0-9_.-]{1,32}`.

## How does it reach the writer?
`ws_agent_undo_reverse()` carries `from_engines` as the reversed field's `to_engines`; `ws_change_apply_record_check()` puts it under `$values['__engines'][<field>]` for the two translation kinds (`ws_assist_tr_values_engines()`); `ws_assist_tr_write()` writes each text with `ws_assist_tr_engine_for()`, `assistant` when none. Applying a change never uses `from_engines`: only a reversed field has `to_engines`.

## What about a change stored before?
It has no `from_engines`: Undo writes its texts as `assistant`, as before.

## Who decided?
Architect (2026-12-19, agent channel note 39): option A, the change record keeps the engine of the text it replaced and Undo puts it back; a new column would have gone back to the architect.

## Where is it tested?
`tests/workspace_assist_translation_hunt_test.php` (`…_from_engines`, `…_undo_restores_engine`).
