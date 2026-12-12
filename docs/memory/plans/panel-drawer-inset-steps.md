---
name: panel-drawer-inset-steps
description: Steps PD1 to PD5 of the floating drawer plan: the default in backend.src.css and Design examples, then the drawers of the store, of settings and of the Workspace checked against the drawing
---

## Where is the plan and the drawing?
- `panel-drawer-inset.md`; the drawing `ui/drawer-inset-drawing.md` (boards A to F). The drawing wins where the two differ.

## PD1: what is the default? (boards C, E)
- In `assets/css/backend.src.css`, the rule that feeds Bootstrap's drawer variables: `--pg-drawer-inset` falls back to 12 px, to 8 px under 576 px; `--pg-drawer-border-radius` to `var(--pg-radius-sheet)` at every width. The comment above it says what the rule does now.
- Every `.drawer` gets the surface `#report_settings` has today: the card's gradient, the 1 px line all round, `--pg-shadow-sheet`. `#report_settings` and `.connections-drawer` lose their own copies, the bottom sheet's two-corner rule with them.
- A sheet from the bottom leaves the gap at the left, the right and the bottom; its bottom gap adds `env(safe-area-inset-bottom)`.
- The foot: a line above, padding 14 20, no fill. The head: padding 16 12 6 20, no line.
- Design examples (`design_examples.php`) gains "Drawer": one from the right and one sheet from the bottom, opened by a button each, built as board C.
- Opened: Design examples, an order report's settings, Connections, the bell's drawer. Memory: `ui/look-sheet-dialogs.md` and `ui/bootstrap-6-codemod.md` corrected, a file for the default.

## PD2: which drawers of the store and operations? (board D)
- `add_order.php`, `pack.php`, `view_pick_waves.php`, `edit_queue_place.php`, `view_queue_places.php`, `queue_desk.php`, `edit_volunteer_programme.php`, `view_volunteer_programmes.php`, `includes/fn/volunteer_board_view.php`.
- `view_delivery_problems.php` with `includes/fn/delivery_problems.php`, `includes/fn/shipment_label_chooser.php`, `includes/fn/markets.php`, `marketplace_settings.php`, `includes/fn/supplier_feed_screen.php`, `view_application_programs.php`, `edit_application_program.php`, with their scripts under `assets/js/`.
- Each is opened and ticked against board D's six lines; what breaks is put right in its own rule.

## PD3: which drawers of settings, accounts and tools? (board D)
- `includes/settings/drawer.php`, `api_settings.php` with `includes/api/app_drawer_view.php` and `app_new_view.php`, `includes/privacy_centre_requests.php` with `includes/fn/privacy_requests.php`, `includes/user_permissions.php`, `edit_user.php`.
- `includes/erp/drawer.php`, `includes/fn/accounting_settings_fold.php`, `translations.php`, `messages_surveys.php`, `view_folders.php`, `view_order_report.php`, `view_visitor_report.php`, `includes/fn/legacy_earlier_designs.php`, `assets/js/pg_dash_cards_launch.js`.

## PD4: which drawers of the Workspace? (board D)
- `assets/js/workspace.js`, `workspace_channel_notes.js`, `workspace_table_window.js`, `includes/workspace/wtable_screen_bar.php`, `wtable_screen_grid.php`; rules in `backend_ws_assist.src.css` and `backend_ws_table_card.src.css`.
- A drawer a file opens that these lists miss belongs to the step whose area it is in; PD4 greps `drawer-end` and `drawer-bottom` once more and takes what is left.

## PD5: what does the close-out do?
- Moves what lasts into `ui/` (the default's file, `ui/look-sheet-dialogs.md`), removes the drawing folder, `ui/drawer-inset-drawing.md` and the two plan files.

Related: docs/memory/plans/panel-drawer-inset.md, docs/memory/ui/drawer-inset-drawing.md, docs/memory/workflow/decisions-made-panel-21.md
