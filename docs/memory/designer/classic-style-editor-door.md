---
name: classic-style-editor-door
description: The editor's open of a classic style row sends a designer to the move's dry run; the converting save needs the classic=1 open of the style in the session
module: classic_style_door
---

## Where does the editor send a classic style?
- `edit_system_style.php?id=<style>` for a row that is not `visual_designer`, opened without `classic=1`, sends a designer (roles 0-1) to the same `legacy_to_designer.php?style=<id>#ltd-dry-run` (`pg_classic_style_door()`, pure). Others get the editor's refusal as before; `?component=` is not this door. So the designer home's card, the design chooser and an old link land on the dry run.
- The converting save is the `classic=1` open's alone: that open marks the style in the session (`pg_classic_style_opened_mark()`); a save that would convert an unmarked style is refused (`pg_classic_style_convert_refusal()`), before anything is written.
- Why (architect, 2026-12-06, `decisions-made-product-174.md`): the home's open saved one style alone into a design, no dry run, no frame, no region: a third door. Styles converted that way before stay as they are.

## Tests?
- `tests/classic_style_door_test.php`: the door for each role and open, the save's refusal, and the wiring in `edit_system_style.php` and `includes/designer_screen.php`.

Related: docs/memory/designer/legacy-one-door.md, docs/memory/designer/designer-home-classic-styles.md, docs/memory/designer/classic-style-design-save.md
