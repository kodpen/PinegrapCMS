---
name: no-side-stripe-count
description: How tools/check_look.php counts coloured bars on a left edge (pg_look_bar_count(), the sheets, what is not a bar) and the baseline left: one, the list tables' shown row
---

## How are bars counted?
- `pg_look_bar_count()` in `tools/look_rules.php`: a rule drawing the left or inline-start edge 2 px or wider in a colour (`border-left`, `border-inline-start`, their `-width` with a colour in the same rule), a rule recolouring that edge with a token, or `box-shadow: inset <n>px 0 0` with n ≥ 2. The look's own blocks and keyframes are counted too.
- Not a bar: a line token colour (`--pg-border-color*`, `--pg-rule`, any `*-line`, the designer's `--sd-panel-border`, `--sd-input-border`, `--sd-border*`), a surface token (`--pg-bg-*`, `--pg-surface*`, `--pgie-surface`), transparent, a `var()` width, under 2 px, a selector naming a drag or a drop. Tests on small sheets: `tests/check_look_test.php`.
- Sheets (`pg_look_bar_stylesheets()`): the panel stylesheets of `look-check.md`, plus `workspace_guest.css`, `workspace_approval.css` and the designer's `style_designer.css`, `style_designer_theme_drawer.css`, `style_designer_console.css`.
- A bar written in a panel PHP screen's own `<style>` or markup (`border-start border-4`) is not counted: a step that meets one takes the look of `no-side-stripe.md`.

## How is the baseline kept?
- `tools/check_look.php` keeps `bar` per sheet in `check_look_baseline.json`: a new bar fails, a removed one is a notice and `--update` lowers it. `php tools/check_look.php --bars assets/css/<file>.css` lists a sheet's bars by selector.

## What is the count now?
- 58 when counting began (SS1 #14744); 1 since the close-out (SS6): `backend.src.css` keeps `.pg-list-table-grid > tbody > tr.pg-list-table-selected > :first-child`, the shown row's accent edge awaiting the owner's answer (`list-table-modern-look.md`). Every other sheet is at 0.
- When the owner drops that edge, the rule goes and the baseline goes to 0.

Related: docs/memory/ui/no-side-stripe.md, docs/memory/ui/look-check.md
