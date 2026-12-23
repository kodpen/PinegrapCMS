---
name: tablet-hunt
description: What the hunt over the panel and the site on a tablet (768 to 1180 px, upright and turned) fixed, what read clean, and what was left
---
## What was fixed?
- The Workspace link box closed when the tablet was turned and lost the typed address (`workspace-editor-link-keys.md`).
- On a turned tablet (1024 to 1279 px) the panel's status column stands beside the form column and leaves it about 520 px, less than at 820 px upright. Tables there hid their last columns: the ERP invoice (discount to tax), the expense categories (Offered), the cheques (Status), a quote that is no longer changed (Line total), API settings' Applications (Last used, 24 hours). Their columns part from `xl` (1280 px) now.
- The ERP dashboard showed three cards abreast from `lg`, and Receivables by age cut its amounts. Cash and Bank takes the row until `xl`; the two others share one. `tests/erp_tablet_columns_test.php` holds all of these.

## How is a screen checked for it?
- Compare 820 with 1024 px: a table that fits upright and scrolls when turned stands in an `lg:col-8`. Fill the screen first: an empty table always fits.

## What read clean?
- About 270 panel screens at 768, 820, 1024, 1100 and 1180 px: none slides sideways but Design examples. List tables scroll inside their card.
- Dialogs and menus fit after a turn; a menu closes on a width change, and nothing typed is in one.
- The counter sale with a line, the visual editor, My Notes, the calendars, the boards.
- The starter site's shop path with a filled cart, My Account, order forms, calendars, galleries; the home, booking and shop pages of the 57 design templates, and their opened menus to the last link in a 600 px high window.

## What was left?
- The invoice lines still scroll sideways at 768 to 820 px and at 1280 px, where nine columns do not fit.
- The line editors of a new invoice, quote and waybill scroll sideways below `xl`.
- A real tablet and its keyboard were not at hand: Chromium with touch only.
