---
name: pg-combobox-menu-instance
description: Why every Bootstrap 6 combobox logged "more than one instance per element", lost its arrow keys and let Escape close the dialog, and the two guards in pg_fields.js (#2520, #19512)
---

## Where did the console error come from?
- Bootstrap 6.0.0-alpha.1's `Combobox` constructor calls `new Menu(this._toggle, …)`: a second component on the element that already carries `bs.combobox`. `Data.set()` logs "Bootstrap doesn't allow more than one instance per element. Bound instance: bs.combobox." and does not register the Menu; the combobox keeps working with the reference it holds (`_menuInstance`).
- Because no Menu is bound to the toggle, the document-level `keydown` handler for `.menu` (`Menu.dataApiKeydownHandler`) called `Menu.getOrCreateInstance(toggle)` on every ↑/↓/Home/End inside the list and built one more unbound Menu, with the same error, each time (#2520: every screen with a combobox, one error per combobox at load and one per key).

## What does pg_fields.js do about it?
- `withoutInstanceNoise(fn)` wraps the one `pgUI.combobox.get()` call: `console.error` drops a message containing "doesn't allow more than one instance per element" for that call only and is restored in `finally`; everything else still prints.
- `comboboxKey()`, one `keydown` listener on the window in the capture phase for every combobox: Escape on an open list (in the list, its search box or on the toggle) closes the list, gives the focus to the toggle and goes no further, so the dialog around it stays; the next Escape is the dialog's. ArrowUp, ArrowDown, ArrowLeft, ArrowRight, Home and End on an item go straight to the combobox's own `_handleMenuKeydown()`. Tab, letters and the keys of the search box are left alone.
- Both are a workaround for the alpha library: when a Bootstrap 6 release binds the combobox's Menu elsewhere (or registers it), remove them. Tests: `tests/pg_fields_test.php`, `tests/pg_combobox_keys_test.php`.

## Why on the window and not on the list?
- Bootstrap registers a delegated handler with `addEventListener(…, true)`: the document's `.menu` handler runs before any listener on the list. Until #19512 a listener on the list stopped the keys, too late: each still logged the error, and since the handler kept them the arrows, Home and End never moved past the first item.
- A list without a search box (under eight options) leaves the focus on the toggle when it opens; no handler of Bootstrap's takes Escape there, so the dialog around it closed with what was typed in it.
