---
name: bug-hunt-areas-designer-fx
description: The bug hunt in the visual editor's Interactions (designer_fx.php, pg_fx.src.js, 2026-12-08): what it fixed, what read clean, what was left
module: designer_fx
---

## Which area was hunted?
- `includes/fn/designer_fx.php`, `assets/js/pg_fx.src.js` and `tests/designer_fx_test.php`: one `_fx` effect per node, its `data-pg-fx-*` attributes and how the page plays them.
