---
name: marketplace-settings-layout
description: Marketplaces screen (marketplace_settings.php) on the wide layout: account tiles, work cards in the form column, the account card in the status column, the Settings drawer sections and form-field rows
---

## How is the screen laid out?
- The account tiles stay full width above the columns as the switcher between accounts (#6914).
- Form column (`lg:col-8 2xl:col-9`): the selected account's work cards (Matched products, the webhook, Imported orders, Returns, Questions, What did not go through).
- Status column (`lg:col-4 2xl:col-3`, sticky box at `top:3.3rem`), written after the form column: the account card with its counts, the paused and last-error alerts, Settings (opens `#mp_drawer`) and Test connection (`mp_action=test`).

## How are the Settings drawer and the Connect dialog written?
- Every label and control pair is a v6 `form-field` (`<div class="form-field mb-5">`, `form-label`, the control, a `form-text` hint inside it); the credential rows come from `mp_settings_credential_field()`, so the Connect dialog and the drawer share them.
- The drawer's Account tab (the first; Pricing beside it) follows the Design examples form drawer: the on switch (`status`) as an inner-card row first, then the groups Orders, Stock and prices, Shipping under `pg-text-meta` labels, the switches as inner-card rows with `pg-switch`.
- The name and credentials folded in the Connection row (`pg_settings_fold_row()`, key `mp-connection`); the Danger group (Remove marketplace) last, not drawn for a managed account (#15039, `marketplace-settings-ease-round.md`).
- Field ids, names and what is posted are unchanged; the refused Connect/Save rules are in `marketplace-settings-screen-a11y.md`.

Tests: `tests/marketplace_settings_layout_test.php`.
