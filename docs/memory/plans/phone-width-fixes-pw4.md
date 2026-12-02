---
name: phone-width-fixes-pw4
description: Steps PW4 and PW5 of phone-width-fixes: a phone card shows the name, the first four shown columns and "Details" (owner, poll 26); a panel screen names itself in one line on a phone (poll 25)
---

## What is decided?
- Owner (2026-12-02, agent channel): poll 26 "İlk dört sütun ve Ayrıntılar" (`workflow/decisions-made-product-144.md`); poll 25 "Evet, sayfanın başında bir satır" (`workflow/decisions-made-product-145.md`).

## PW4 (M): what does a phone card show?
- `assets/js/pg_list_table.js`, `assets/css/backend.src.css` (the phone block): every list on the table driver, nothing per list.
- Below 768 px a card is the record's name (the first column), then the first four shown columns in the user's order (the Columns menu: order and hidden), then the row's buttons. A picture and the SEO score count as columns. An empty cell among the four is left out as today and no fifth takes its place: every card of a list shows the same columns.
- "Details": a small quiet button at the end of the card's buttons, drawn when the row has a value the card does not show. It picks the row and opens the details sheet (`ui/list-table-details-narrow.md`), which lists every column as today. The bar's own Details switch stays.
- While quick edit is on, the card shows every column as today: a field behind "Details" could not be typed in.
- Which cells a card shows is a pure function of the order, the hidden set and the count (4: one constant, no setting). The marks are set again when rows load, when the Columns menu changes and when quick edit turns on or off.
- From 768 px nothing changes.
- Tests: Node tests of that function (order, hidden, fewer than four columns, quick edit) and of when "Details" is drawn. Sandbox at 375 px: Products, Orders, Forms; a column moved up in the Columns menu comes onto the card; "Details" from a card; quick edit; 1440 px unchanged; light and dark.
- Memory: `ui/list-table-phone.md` (the card), `ui/list-table-driver-browser.md`.

## PW5 (S): where does a screen say its name on a phone?
- `includes/fn/output.php` (`output_header()`), `assets/css/backend.src.css`; no screen's own file.
- Below 768 px a screen that passes a `heading` shows its name in one line above its content, under the breadcrumb strip: the name alone, cut with an ellipsis; no description, no count, no popover. The top bar stays as it is.
- A screen whose breadcrumb trail ends in the same words as its heading gets no line: the trail names it already (compared as plain text).
- One heading of rank 1 at every width: the bar's `h1` is not drawn below 768 px, the line not from 768 px.
- A screen with no top bar (Page Design Studio) gets no line. A status line a screen prints because the heading is hidden (`erp_cheque.php` and the others of `ui/panel-top-bar-phone.md`) stays.
- Tests: `tests/panel_header_phone_test.php` gains the line's markup, its media rules and the trail case. Sandbox at 375 px: Orders, Products, Shipping methods, the dashboard, an edit screen with a breadcrumb, the File Manager; 1440 px unchanged; light and dark.
- Memory: `ui/panel-top-bar-phone.md` (what a screen must do because the heading is hidden).

## Which order?
- PW4 and PW5 share only the stylesheet and can run together. PW4 needed PW1, which has landed (#12914).

Related: docs/memory/plans/phone-width-fixes.md, docs/memory/ui/list-table-phone.md, docs/memory/ui/details-panel-rule.md, docs/memory/ui/panel-top-bar-phone.md
