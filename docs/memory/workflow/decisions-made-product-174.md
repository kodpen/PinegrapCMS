---
name: decisions-made-product-174
description: Decisions made, product part 174 (2026-12-06): a classic style opened from the Page Design Studio home goes through the move screen's dry run; the converting save is the move's alone
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-173.md`.
- This one is the architect's reading of decisions already made; it was not asked of the owner.

## How is a classic style that the Page Design Studio home lists opened? (architect, 2026-12-06, agent channel message 789)
- Found by a bug hunt (#13900): a classic style with a page that has a tree is listed on the home (`designer/designer-home-classic-styles.md`) and opened as `edit_system_style.php?id=<style>` without `classic=1`. The first Save turned the style into a design: one style alone, with no dry run, no frame and no region converted.
- The record already answers it. Owner (`decisions-made-product-21.md`, `decisions-made-product-43.md`): a move starts only from a designer, after the dry run, and styles that share a CSS and JS set move as one Legacy design. `designer/legacy-one-door.md`: two doors gave two results.
- Decided: one door here too. The editor's open of a row that is not a visual design, without the run's own `classic=1`, sends a designer (roles 0-1) to `legacy_to_designer.php?style=<id>#ltd-dry-run`; anyone else gets the refusal they got before. One place, so the home's card, the design chooser and an old link all land there.
- The converting save is the move's alone: a save that would convert a style the editor did not open as classic is refused.
- The style keeps its place on the home; a button there reads "Open in the Page Design Studio", as on All Page Styles.
- Not chosen: leaving it (a third door, against the two decisions), linking the home to the `classic=1` open (it converts no region; no button links to it).

## What does it change for running sites?
- No schema. The first Save already made such a style a design, so no style stays "classic with a tree page" after one save; from now on that first open shows the dry run instead. A page with a tree keeps it through the move.
- A style converted that way before stays as it is; designs moved earlier are the legacy-editable steps' (`designer/legacy-editable-overview.md`).

Related: docs/memory/workflow/decisions-made.md, docs/memory/designer/legacy-one-door.md, docs/memory/designer/designer-home-classic-styles.md, docs/memory/designer/classic-style-to-design.md
