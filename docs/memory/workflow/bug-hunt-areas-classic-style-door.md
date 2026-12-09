---
name: bug-hunt-areas-classic-style-door
description: The bug hunt of the classic style door (2026-12-09): a manager's editor of a classic row refused only at Save, a converted style's classic=1 open erroring; what was read clean
---

## What was hunted?
- `includes/fn/classic_style_door.php` (`pg_classic_style_door()`, the convert refusal, the opened mark), its call in `edit_system_style.php` and the converting save in `includes/designer_screen.php`: each role, a classic and a component open, a style converted in another tab, the mark kept or cleared.

## What was fixed?
- A manager or user opening `edit_system_style.php?id=<classic style>` got the full editor, and every Save was refused with "Only a designer can open a classic style in the Page Design Studio." after the work was done. Now refused at the open with the same words (`pg_classic_style_open_refusal()`).
- A `classic=1` open of a style already made a design (converted in another tab, then reloaded; an old link) showed the error "This style is already a design.". Now it opens the design's editor (`pg_classic_style_door()`).
- Tests: `tests/classic_style_door_test.php`. Rules now: `designer/classic-style-editor-door.md`.

## What was read and found clean?
- The mark: set only after a successful classic open, cleared by the converting save; a failed save keeps it for the retry. A mark left by an open never saved does nothing, as every other open of a classic row by a designer goes to the dry run and no code turns a design back into a classic row.
- The move run converts without the mark (`legacy_to_designer_run.php`), as decided; the stale mark of a style it converted is harmless.
- Two tabs on one classic open: the second save is a plain design save, and its converted tabs read their base from the row (`pg_page_base_is_stale()`), so it does not overwrite the first save's trees.
- `?component=` always resolves to a visual design (`pg_designer_component_style()`), so the converting check never meets it.

## What was left?
- Nothing open from this hunt.
