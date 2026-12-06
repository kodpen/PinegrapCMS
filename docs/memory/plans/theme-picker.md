---
name: theme-picker
description: Plan (owner 2026-12-06): one theme picker with ready themes for the installer's Design step, the New design window and the designer, as drawn; steps TP1-TP7
priority: 6
---

## What is asked?
- Owner (2026-12-06, agent channel message 805): "tema seçiciler modernlessin hem install da hem tasarımcıda anlamak çok güç". His answer to the drawing (poll 57, message 816): "Çizildiği gibi" (`workflow/decisions-made-product-177.md`).
- One picker in three places: ready themes first (a look and a palette worn by one click), the two lists one step below, the dressed page always in sight.

## Where is it drawn and described?
- The drawing: `designer/theme-picker-drawing.md`. In words: the picker [[theme-picker-screens]], its three places [[theme-picker-places]]. The families, the tones and the ready pairs: [[theme-picker-data]]. How the parts hang together: [[theme-picker-parts]].
- A part is copied from the Design examples screen ("Choice cards", "Segmented control and status", "Drawer"); the picker itself joins that screen in TP2.

## Which steps are there?
- TP1 (S, `free`) The catalogue: a `family` on every look, a `tone` on every palette, the twelve ready pairs, a template's pairs in order, the dark colours a card needs; tests. No screen.

- TP2 (M, `free` after TP1) The picker's script and stylesheet, drawn from the catalogue, shown as the pattern "Theme picker" on the Design examples screen in its three widths, light and dark.

- TP3 (S, `free` after TP2) The installer's Design step wears it: four cards beside the home page picture, "All themes"; the chips and dots go.

- TP4 (S, `free` after TP2) The New design window's Template tab: the "Theme" row and the picker under it; the box of chips and dots goes.

- TP5 (M, `free` after TP4) The designer's drawer: the top bar's "Theme" button, the cards and the two lists, each click redrawing the canvas, "Undo" and "Done".

- TP6 (M, `free` after TP5) Settings › Theme's "Theme" row in place of the cards; "Make your own look" and "Your own colours" opened inside the drawer; the old cards' code removed.

- TP7 (S, after TP3 and TP6) Close-out: what is left of the old pickers removed, the overview `designer/theme-picker.md`, the files it makes stale corrected, this plan's files deleted. Its PR body names the changelog line: `[NEW] Added ready themes: a look and a colour palette chosen together in one theme picker, at installation, in the New design window and in the Page Design Studio.`

## Who builds it, in which order?
- This plan's holder, the architect, marks lines `free`. A line "free after X" is a coordinator's to give out once X has landed.
- TP3 and TP4 may run side by side: one changes `includes/install/design.php` and `install/index.php`, the other `pg_designer_template_theme_picker()` in `includes/designer_screen.php`. TP5 waits for TP4 because both change `includes/designer_screen.php`.
- Sizes: S about 300 product lines, M one PR of about 1,000.
- Every step from TP2 on opens its screen on a sandbox with the Restaurant template, light and dark, and fills the PR's "Screen check". Memory: one file a step in `designer/` (`theme-picker-<part>.md`); TP3 corrects `platform/install-design-step.md`.
- No schema change, no new table, no change to what a design stores.
