---
name: bug-hunt-areas-phone-width-fixes
description: Screen hunt of the phone-width fixes (PW1-PW5) at 390 and 1440 px, light and dark (2026-12-03, #13122): four faults fixed; what was opened and read clean
---

## Which area was it?
- The PW1-PW5 PRs (#12914, #12918, #12930, #12967): a list scrolls with the page on a phone, a disabled save-bar button is solid, the counter sale on a phone, the phone card's four columns, a screen's name on a phone.

## What was opened on the sandbox?
- Every root screen calling `pg_page_shell()` (308) at 390 px, light: page scroll width, elements past the window, elements cut by a clipping box, PHP errors in the HTML, script errors, the phone name line and the first card's cells.
- At 390 and 1440, light and dark: Products, Pages, Users, All Styles, Contacts, All Orders, the counter sale (empty, two lines, scrolled to the save bar, touch), Create Offer's save bar, the Planning board; a card's "Details" tapped on Products and Pages; the Interface tour on a phone and a desktop; the dialogs of Pages, Offers, Product Builder and Edit User at 390.

## What did it fix?
- The Planning board's toolbar ran 16 px past a 390 px screen (`workspace/plan-board-grid.md`).
- A phone card cut a long name in a `.text-nowrap` cell (`ui/list-table-phone-card-values.md`).
- A card's "Details" left focus under the sheet, with no Escape (`ui/list-table-phone-card-values.md`).
- The Interface tour told a phone the screen's name sat in the top bar (`ui/panel-phone-screen-name.md`).

## What read clean?
- No other page wider than 390 px. The phone name line on 92 screens, none where the trail ends in the same words. Cards: name, four columns, buttons, "Details" only when a value is left out. The list's bar sticks under the top bar in both themes. Counter sale: placeholder fits, one "Complete the sale", no key hints on touch. The save bar's disabled "Create · 1 missing" is solid in dark. Every dialog opened inside 390 px.

## What was left?
- Nothing went to an issue. Seen and left as built: Contacts' card leads with the picture (its first column); All Orders' current-filter total draws a flat line beside ₺0,00 when the period is empty.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/list-table-phone.md, docs/memory/ui/panel-top-bar-phone.md
