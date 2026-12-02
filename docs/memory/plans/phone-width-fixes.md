---
name: phone-width-fixes
description: Plan (owner 2026-12-02): what the toured screens show at 375 px; steps PW1-PW5: a list's scroll and card, the save bar's disabled button, the counter sale, the card's four columns, a screen's name
priority: 6
---

## What is asked?
- Owner (2026-12-02, agent channel): "kontrol ettiğin ekranları mobilde kontrol et". Checked at 375x812: the dashboard, the Flows screens, the lists of orders, products, forms, contacts, calendars, shipping methods and offers, an order, the counter sale, the create screens of a contact, a campaign and a product, the File Manager. No screen scrolls sideways.

## What was seen?
- A list is a scroll box inside the page: `.pg-list-table` ends at the window's foot (`max-height` from `--pg-list-table-top`) and its rows scroll inside, with `overscroll-behavior: contain`. Under a phone's toolbar the box is 279 px tall on Forms (a record's card is 411 px) and 465 px on Products (a card 660 px): one record does not fit, and the page scrolls too.
- The phone card prints every column, the empty ones too: a product is 17 lines, four with nothing beside the label; a form entry 4 of its first 8.
- The floating save bar has no surface (`nav.buttons.navigation`, by design). Its main button while disabled ("Create · 1 missing" on Offers, `#pg-if-save`) is drawn at 65% opacity: the form's text shows through its label.
- Counter sale (`add_order.php`): key hints (F2, F4, F9) on a phone; at the page's end "Complete the sale" stands twice, in the page and in the floating bar; the product box's placeholder is cut.

## Which rules hold?
- The phone card (owner, poll 26, `workflow/decisions-made-product-144.md`): the name, the first four shown columns and the buttons, "Details" for the rest; before, every column (owner #2255). A column with no value is left out, as the details panel leaves it out (`ui/details-panel-rule.md`). A quick-edit field is a value even when empty; the name and the row's buttons always show.
- From 768 px a list keeps its frame filling the window.
- Below 768 px a screen says its name in one line above its content (owner, poll 25, `workflow/decisions-made-product-145.md`); the top bar stays (`ui/panel-top-bar-phone.md`).
- The bar gets no surface of its own; a button on it is filled, as the ghost button already is (`backend.src.css`, the comment at `nav.buttons.navigation .btn-solid.theme-secondary`).

## Which steps?
- PW1 (M) List table on a phone: the list scrolls with the page; the card leaves out a cell with no value. Opened on a sandbox.
- PW2 (S) Save bar: a disabled button on a floating bar is solid. Opened on a sandbox.
- PW3 (S) Counter sale on a phone: no key hints, one "Complete the sale", a placeholder that fits. Opened on a sandbox.
- PW4 (M) Phone card: the name, the first four shown columns, "Details" for the rest. Opened on a sandbox.
- PW5 (S) A screen's name in one line on a phone. Opened on a sandbox.

## Which order?
- PW1 (#12914) and PW2 (#12918) have landed; PW3 is #12930. PW4 and PW5 can run together.
- Details: `phone-width-fixes-steps.md` (PW1 to PW3), `phone-width-fixes-pw4.md` (PW4, PW5).

## Close-out
- PW4 corrects `ui/list-table-phone.md`, PW5 `ui/panel-top-bar-phone.md`. The worker of the step that lands last deletes the plan's three files.

Related: docs/memory/ui/list-table-phone.md, docs/memory/ui/list-table-driver-browser.md, docs/memory/ui/panel-top-bar-phone.md, docs/memory/plans/phone-width-fixes-pw4.md
