---
name: classic-style-editor-door
description: The editor's open of a classic style row sends a designer to the move's dry run; the converting save needs the classic=1 open of the style in the session
module: classic_style_door
---

## Where does the editor send a classic style?
- `edit_system_style.php?id=<style>` for a row that is not `visual_designer`, opened without `classic=1`, sends a designer (roles 0-1) to the same `legacy_to_designer.php?style=<id>#ltd-dry-run` (`pg_classic_style_door()`, pure). `?component=` is not this door. So the designer home's card, the design chooser and an old link land on the dry run.
- A manager or user opening such a row gets "Only a designer can open a classic style in the Page Design Studio." at the open (`pg_classic_style_open_refusal()`, pure), the words the save refuses with. Before the bug hunt of 2026-12-09 the editor opened and every Save was refused after the work.
- A `classic=1` open of a row that is a visual design by now (converted in another tab, the browser's history, an old link) goes to `edit_system_style.php?id=<style>`, the design's editor, instead of the error "This style is already a design."
- The converting save is the `classic=1` open's alone: that open marks the style in the session (`pg_classic_style_opened_mark()`); a save that would convert an unmarked style is refused (`pg_classic_style_convert_refusal()`), before anything is written.
- Why (architect, 2026-12-06, `decisions-made-product-174.md`): the home's open saved one style alone into a design, no dry run, no frame, no region: a third door. Styles converted that way before stay as they are.

## Tests?
- `tests/classic_style_door_test.php`: the door for each role and open, the converted style's classic open, the manager's open refusal, the save's refusal, and the wiring in `edit_system_style.php` and `includes/designer_screen.php`.

Related: docs/memory/designer/legacy-one-door.md, docs/memory/designer/designer-home-classic-styles.md, docs/memory/designer/classic-style-design-save.md
