---
name: panel-light-draw-census
description: Every blur and endless animation of the panel, the Workspace and the designer has its pg-light-draw twin or a reason in tests/panel_light_draw_census_test.php; what counts as a twin, --pg-wash-base
---

## What must a new blur or endless animation bring?
- Its light twin, in the same PR. `tests/panel_light_draw_census_test.php` reads `assets/css`, `assets/js`, the root's PHP files and `includes/` (rules written in PHP and scripts too) and fails on one that has neither a twin nor a reason.
- The blur itself is taken away by one universal rule (`panel-light-draw.md`). A blur's twin is the ground the words stand on without it, one of:
  - the rule's `background` is `var(--pg-surface-float)`, opaque under the class;
  - a see-through wash mixes into `var(--pg-wash-base, transparent)` in place of `transparent`: nothing while the blur is drawn, `--pg-surface-1` at 92 % under the class;
  - a rule of `html.pg-light-draw <the same selector>` with a `background`.
- An endless animation's twin is `html.pg-light-draw <the same selector>` with `animation: none` or `display: none`.
- An endless animation is also named in the covered page's rule (`panel-covered-page-still.md`).
- Needs none (a spinner, a dot, an opaque scrim): one line with the reason in the test's list, by keyframes or selector. A reason whose style is gone fails too.

## Why is it not in tools/check_look.php?
- That tool holds counts that may only fall, in the panel's stylesheets. This is a yes or no for each rule, and it reads scripts and PHP as well.

## What did the census find? (2026-12-22)
- Without a twin until then: the Workspace's and the Assistant column's drop overlays (`.ws-drop-overlay`), File Manager's (`#explorer_upload_overlay`) and the wait over Orders while Export for Paraşüt runs (`.pg-parasut-export-wait`). Their 10 to 70 % washes let the page read through the words once the blur was gone. All four now stand on `--pg-wash-base`.
- File Manager's thumbnail placeholders (`.item-thumb.pg-lazy`): 120 moving gradients took the screen from 60 to 53-55 frames a second, so they stand still under the class.
- All other loops stay: a skeleton of 40 bars, 12 live pictures of 420 x 280 px and a slide's skeleton of 1300 x 800 px each stayed at 60.
- The Assistant column over the Settings window (`assistant-panel-over-window.md`) adds no blur and no loop.
- Not the panel's, so not reached: the visitor's error page (`router.php`), a designer block's or component's own CSS, the chat bubble on a site.

Related: docs/memory/ui/panel-light-draw.md, docs/memory/ui/panel-frame-cost.md, docs/memory/ui/panel-covered-page-still.md
