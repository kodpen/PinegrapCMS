---
name: bug-hunt-areas-canvas-save-templates
description: Bug hunt of a canvas saved into Files, the Canvas templates card and a canvas made from a template (2026-12-08, #14447): three faults fixed, what read clean, what was left
---

## What was the area?
- `includes/workspace/canvas_save.php` (an agent's save into Files through the proposal route, by tier), `canvas_templates_card.php` (Site Settings › Assistants and agents › Canvas templates), `canvas_template_fill.php` (a canvas made from a template); `includes/fn/canvas_templates.php`, the route rows in `api_canvas.php` and the file kind in `changes.php` read only.

## What did it fix?
- Canvas templates card: any save of the Assistants and agents settings took off a template marked in the Artifact Canvas after the page was opened (it had no box, so it counted as unticked). The card now posts the ids it drew; one not drawn stays while it is still a canvas, and the save is one `pg_config_text_claim()` (`workspace/agent-canvas-templates.md`).
- A canvas made from a template with a picture filled kept the old photo's Unsplash or Openverse credit and its alt text, so the editor's panel credited a photographer for the agent's picture. `ws_canvas_template_fill()` drops `credit` and `alt` with `fileName`.
- An agent's save named "Report v1.2" or "Sales 2026.12 summary" became "Report v1.png" / "Sales 2026.png": `ws_canvas_save_name()` cut at the last dot. Only a picture's or a .pptx's extension is replaced now (`workspace/agent-canvas-save.md`).
- Tests: `tests/workspace_canvas_templates_test.php` (`settings_keep_marked_since`, `fill_drops_old_credit`), `tests/workspace_canvas_save_test.php` (`save_name`).

## What read clean?
- The save's refusal order and its check again on apply, the pending 409, the folder, bin and edit checks, the format list, the tier route and the decision; the .pptx's slides in playing order and the one-scene case; the template list's parse, toggle, the 50 limit and the mark's claim; the fill's refusals, names shared by two layers, the locked layer, the 2000-letter bound; the card's escaping, its drawer copies and their twin script.

## What was left?
- A save's temporary slide JPEG that fails half written in `ws_canvas_save_jpeg()` is not deleted from `data/` (it is never listed in `$slides`): small and rare.
- A fill whose layer names are "0", "1"… sent as a JSON object decodes as a PHP list and is refused as `fill`: rare names.
- No sandbox run: the card's markup gains only hidden inputs, nothing drawn changes.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/agent-canvas-templates.md, docs/memory/workspace/agent-canvas-save.md
