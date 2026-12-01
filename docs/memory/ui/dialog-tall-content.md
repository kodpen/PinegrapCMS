---
name: dialog-tall-content
description: Every non-full-screen dialog's body scrolls by one CSS rule, pg-dialog-scrolls draws the foot's line, pg-dialog-overflow opts out, no dialog-scrollable (#12602, #12630)
---

## What symptom did it fix?
- Owner (2026-11-30): Designs › "Shared components and system widgets" › "Delete selected (254)" ran many screens long; "No" and "Delete (254)" stood under the screen's edge and nothing scrolled, so the delete could not be confirmed.
- Cause: Bootstrap 6 limits an open `.dialog`'s height but leaves it `overflow: visible`; only `dialog-scrollable` made `.dialog-body` scroll. A modal dialog sits in the top layer, so the page behind cannot be scrolled to the buttons. About two thirds of the panel's dialogs lacked the class.

## What is the rule now?
- `assets/css/backend.src.css`: every open dialog that is not `.dialog-fullscreen` scrolls its `.dialog-body` (`overflow-y: auto; min-height: 0`); a `<form>` between the dialog and its body becomes a flex column so the height limit reaches the body. Head and foot stay in view.
- Written under `:where()`, weight of one class: a screen's own body rule (an inner scroll chain, `overflow: hidden`) still wins.
- A new dialog needs nothing: never add `dialog-scrollable` to panel markup; it was taken out of 32 places and out of `pgUI.dialog.build()` under Bootstrap 6 (its `scrollable` option stays for 5). `tests/dialog_tall_content_test.php` keeps it out.

## How does the foot get its line?
- `pgUI` (`assets/js/pg_ui.js`, `watchScrolls()`) sets `pg-dialog-scrolls` on an open dialog whose body has more than it shows: checked on `shown`, then by a `ResizeObserver` on the body for Ajax fills, removed on `hidden`. The foot's top line is drawn from that class (look: `look-sheet-dialogs.md`).

## When does a dialog opt out?
- `pg-dialog-overflow` on a dialog whose short body hangs an absolute list out of it: Visual editor › "Save to my library" (`.sd-lib-offers`).
- Date pickers and combobox lists are not cut: they hang off the dialog through `pgUI.overlayHost()` / select2's `dropdownParent`, not off the body (seen on Content review › "Set date").

## What did the census find?
- 66 dialogs lacked the class (60 in markup, 6 built with `el()`). No Bootstrap `.menu` inside a body; pickers/comboboxes: "Set date", Hot contacts › "Remind me", "Book a pickup", Page bundles › "Add a copy of a page".
- Lists that grow with data (the ones fixed): Barcodes, Modify Pages / Modify Files, Release notes, ERP receipt, order dialogs, Paraşüt invoice detail, Workspace › New table, the designer's page pickers and Make template.
- Own scroll chain, unchanged: `wsf-quick`, `pg-picker`, `pg-pfield-sheet`, `ws-preview-modal`, designer Settings (`sd-settings-main`), `ws-palette`. Full-screen dialogs, drawers, `.pg-open-sheet` and site pages (Bootstrap 5.3 `.modal`) are outside the rule.

## What does a confirmation hold?
- How many and the first ones by name; a list inside it is cut and counted ("+N more"), never the whole data. `pgConfirm()` (`assets/js/backend.src.js`) relies on the rule above. Designs' delete names 20 rows, five pages each (`shared-components-panel.md`).
