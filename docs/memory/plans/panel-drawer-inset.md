---
name: panel-drawer-inset
description: Plan (owner 2026-12-12): every drawer of the panel and the Workspace floats off the screen's edge as Bootstrap 6 builds one, with the dialog's corner and surface; steps PD1-PD5
priority: 6
---

## What is asked?
- Owner (2026-12-12, `workflow/decisions-made-panel-21.md`): drawers are pressed against the screen's edge because the panel removes Bootstrap 6's gap. Bring the gap back on every drawer, and weigh the corner anew.
- How it looks: the drawing, `ui/drawer-inset-drawing.md`. Where these words and the drawing differ, the drawing wins.

## What is there today?
- One rule in `assets/css/backend.src.css` (after "v6 declares the drawer's variables unlayered too") gives every drawer `--bs-drawer-inset: var(--pg-drawer-inset, 0px)` and `--bs-drawer-border-radius: var(--pg-drawer-border-radius, 0)`: flush and square, the look before Bootstrap 6.
- `#report_settings` and `.connections-drawer` set `--pg-drawer-inset: 12px` and `--pg-drawer-border-radius: var(--pg-radius-sheet)` from 576 px up, with the card's gradient and `--pg-shadow-sheet`. Nothing else floats.
- 48 files open a drawer from the right (`drawer-end`), 18 a sheet from the bottom (`drawer-bottom`). The Design examples screen shows no drawer.

## What does it never do?
- Change what a drawer holds, how it opens or closes, its width or height, a field, a label or a request.
- Touch the main menu's drawer on a phone or the Page Design Studio's "Theme" drawer.
- Add a class a screen must carry: the default changes, a drawer's markup stays.

## Which steps? (claim as `[plan:panel-drawer-inset] <step>`)
One after another: they share `assets/css/backend.src.css`. What each builds: `panel-drawer-inset-steps.md`.

- PD1 (M) The default: gap, corner, surface, the phone, the Design examples screen. Screen step.
- PD2 (M) The store's and operations' drawers checked against board D. Screen step, after PD1.
- PD3 (M) The settings', accounts' and tools' drawers. Screen step, after PD2.
- PD4 (M) The Workspace's drawers. Screen step, after PD3.
- PD5 (S) Close-out, after the four.

## What does every step keep?
- `php tools/check_look.php` and `php tools/check_bs6.php --strict` green; the bundles are built to try and never committed.
- No colour, radius or gap written as a number where a token holds it (`--pg-radius-sheet`, `--pg-surface-1`, `--pg-shadow-sheet`).
- Each drawer of the step opened on a sandbox at 1440 and 390 px, dark and light, once by keyboard only (focus goes in, Esc closes, focus returns); "Screen check" ticks the numbers of its boards.
- A fault met in a drawer is put right in the same PR (`workflow/screen-step-fixes-what-it-meets.md`).

## What is left out?
- A drawer opened from another drawer: both keep the same place, the newer on top; no offset is drawn.
- New drawers or a change of a drawer to a dialog.

Related: docs/memory/ui/drawer-inset-drawing.md, docs/memory/workflow/decisions-made-panel-21.md, docs/memory/plans/panel-drawer-inset-steps.md, docs/memory/ui/look-sheet-dialogs.md
