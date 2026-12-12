---
name: panel-drawer-default
description: Every panel drawer's default: 12 px gap (8 under 576 px), 20 px corner, the card's surface, head/body/foot paddings, the bottom sheet's safe area; where the rules sit
---

## What does every drawer look like now?
- It floats off the screen's edge, as Bootstrap 6 builds a drawer: 12 px on every side it does not come from (top, right and bottom for `drawer-end`), 8 px under 576 px. Corner: `--pg-radius-sheet` (20 px) on all four, at every width; never Bootstrap's 12 px.
- Surface: the card's gradient (`--pg-surface-1` to `--pg-surface-2`), a 1 px line all round (`--pg-border-color-translucent`), `--pg-shadow-sheet`. The scrim is Bootstrap's and shows in the gap; a click there or Esc closes the drawer.
- Head: padding 16 12 6 20, no line; the title carries `.pg-title-section` (17/650, Display cut) and the close is a `pg-icon-button` with `data-bs-dismiss="drawer"`. Body: padding 10 20 14, the only part that scrolls. Foot: a line above, padding 14 20, no fill; a hint at the left, "Cancel" (ghost) before the filled main button.
- A sheet from the bottom (`drawer-bottom`) floats too: the gap left, right and bottom, the bottom one plus `env(safe-area-inset-bottom)`; its height keeps clear of the top gap.

## Where are the rules?
- `assets/css/backend.src.css`, two places. The gap and the corner: the unlayered bridge near the end ("v6 declares the drawer's variables unlayered too"), `--bs-drawer-inset: var(--pg-drawer-inset, 12px)` with an 8 px fallback in `@media (max-width: 575.98px)`, `--bs-drawer-border-radius: var(--pg-drawer-border-radius, var(--pg-radius-sheet))`. `tools/bs6_switch_tokens.php` writes the same text; `tests/bs6_switch_tokens_test.php` keeps the two equal.
- The surface and the paddings: `:where(.drawer)`, `:where(.drawer .drawer-header|-body|-footer)` and `:where(.drawer.drawer-bottom)` in `@layer custom`, after "v5's dialog and drawer titles". The parts match at any depth: most drawers wrap them in a `<form>` or a flex `<div>`. `:where()` weighs nothing, so any screen rule wins wherever it stands.
- The title: `.drawer :where(.drawer-title)` gives the section title's 17/650 in the Display cut; one class of weight beats the `h5` most titles are, and a screen's title rule of two classes wins.

## How does a screen change it?
- Width and height: `--pg-drawer-width` (default 400 px) and `--pg-drawer-height` on the screen's own class, never `--bs-drawer-*` (`bootstrap-6-codemod.md`). Bootstrap caps a drawer at the screen less the two gaps.
- A screen never sets the gap or the corner again; `--pg-drawer-inset` and `--pg-drawer-border-radius` stay for a drawer that must differ, none today.
- A utility on a part (`p-5`, `border-top`, `border-bottom`) beats the default: a drawer's foot carries no padding or line class of its own.
- Its own head, body or foot rule wins over the default (`#report_settings`, `.connections-drawer`, the bell's `#notifications`). A fill of a head, foot or row is cut by the corner (Bootstrap's `overflow: hidden`).

## What does it leave alone?
- The main menu's phone drawer (`.software-sidebar`, no `.drawer`) and the Page Design Studio's "Theme" drawer (`.sd-theme-drawer`, no `.drawer`) keep the edge.
- A drawer's content, width, height and opening.

## Where is it shown?
- Design examples › "Drawer" (`pg_look_examples_drawer_section()` in `includes/fn/look_examples.php`): two buttons open a real drawer from the right ("New shift") and a sheet from the bottom ("Print a label") in each pane and in the phone frame; `tests/look_examples_test.php`.

## Why?
- Owner (2026-12-12, `workflow/decisions-made-panel-21.md`): drawers were pressed against the edge because the bridge set Bootstrap 6's gap to 0 and the corner square, the look before Bootstrap 6. Only the report settings and Connections drawers floated, each with its own copy of the surface, now removed.

Related: docs/memory/ui/panel-drawer-store-drawers.md, docs/memory/ui/look-sheet-dialogs.md, docs/memory/ui/bootstrap-6-codemod.md, docs/memory/ui/pg-ui-adapter.md
