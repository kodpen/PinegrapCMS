---
name: panel-drawer-backdrop
description: A drawer's and the Settings window's backdrop only dim the page with --pg-scrim, never blur it (backdrop-filter none, no filter in the transition); where the rules sit
---

## What does a drawer's backdrop look like?
- Every drawer in the panel and the Workspace, the phone's bottom sheets included, dims the page behind with the look's scrim, `--pg-scrim`: `rgba(22,27,38,.3)` light, `rgba(3,4,7,.6)` dark. The page stays sharp.
- An open drawer's `::backdrop` computes `backdrop-filter: none`, not a zero blur: no filter layer is built at all. Its transition fades only the colour (`background-color`, `display`, `overlay`).
- The main menu's phone drawer (`.software-menu-backdrop`, no `.drawer`) fades in the same `--pg-scrim`; it never blurred.

## Where are the rules?
- `assets/css/backend.src.css`, unlayered, right after the bridge's drawer variables (`.drawer` and its `sm:`…`2xl:` variants): `--bs-drawer-backdrop-bg: var(--pg-scrim)`, `--bs-drawer-backdrop-blur: 0px`, then `.drawer::backdrop { backdrop-filter: none }` and the transition without `backdrop-filter`.
- Unlayered beats v6's components layer, its `@starting-style` included. The colour stays a variable, not a `background-color` on `::backdrop`: set there, it would also beat v6's starting `transparent` and the fade-in would be lost.
- The block sits outside the text `tools/bs6_switch_tokens.php` writes, so `tests/bs6_switch_tokens_test.php` is untouched.
- `tests/drawer_backdrop_dim_test.php` reads the source: no drawer backdrop rule blurs, one sets `none`, no transition names `backdrop-filter`, the scrim values.

## And the Settings window?
- The same: its `::backdrop` computes `backdrop-filter: none` over `--pg-scrim`, acrylic look on or off, and its transition fades only the colour. Unlayered rules `.pg-settings-modal.dialog::backdrop` right after the drawer block; `--bs-dialog-backdrop-blur: 0px` in its own rule. Pinned by `tests/settings_backdrop_dim_test.php`.
- The acrylic look no longer frosts its side column or the dialogs of `#pg_settings_modal_extras` (`settings-card-chrome.md`).

## What does it leave alone?
- Other dialogs: an unblurred backdrop (`.dialog`, `--bs-dialog-backdrop-blur: 0px`).
- The acrylic look's menus and popovers (`.menu.backdrop`, `.popover.backdrop`), and a drawer's surface, shadow, padding and corners (`panel-drawer-default.md`).

## Why?
- Owner (2026-12-18, the decisions list's entry of #16341): the Workspace's task drawer was reported as lagging; Bootstrap 6's 8 px blur, animated over 0.3 s on every open, is the strongest suspect. Bootstrap's own 25 % body colour no longer separates the page once the blur is gone, so the look's scrim replaces it. Built by #16350.
- Owner (2026-12-18, agent channel message 3654): after #16350 he sees no lag on dev.pinegrap.com; kodpen.com is tried after its next beta, and he writes only if it lags there.
- Owner (2026-12-21, issue #17207): the bell's drawer and the Settings window still blurred the page and lagged on open. Measured on a sandbox: the bell's `::backdrop` was already `none` in every frame of its open, both themes, acrylic on or off, with the bundle `development` builds; a site still blurring there runs an older build or a cached sheet. The Settings window blurred 2 px, and 20 / 100 px on its side column in the acrylic look: all removed (#17207).

- Measured in the owner's browser (2026-12-21, `panel-frame-cost.md`): the lag under an open Settings window was the dashboard behind it (Glass cards, the dial's twinkle, no graphics acceleration), not this backdrop.

Related: docs/memory/ui/panel-drawer-default.md, docs/memory/ui/look-sheet-dialogs.md, docs/memory/ui/look-settings-screens.md
