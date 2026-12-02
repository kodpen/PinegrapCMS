---
name: list-row-keys
description: Keys in a list table driver row (pg_list_table.js Driver.prototype.key): Enter opens and Space selects only from the row itself; a row's link or button keeps Enter and Space, a field every key
---

## Which keys does a row take?
- On the row (or a plain cell): Enter opens the row (its `a[data-pg-open]`, else its first cell link), Space toggles its selection, Up and Down move between shown rows (Shift extends the selection), Escape clears the selection, Ctrl+A selects every row.
- On a control of the row (`a`, `button`, `summary`, `[role=button]`, `[role=link]`): Enter and Space are the control's own; the arrows still move rows.
- In a field (`input`, `select`, `textarea`, `[contenteditable]`): every key is the field's, Ctrl+A on its text among them. A quick edit stops its keys itself (`list-quick-edit-keyboard.md`).

## What did it fix?
- Before (found 2026-12-02): Enter on Pages' Preview link opened Edit Page, on a contact's e-mail link opened the contact, on the SEO score opened the page instead of its details; Space on a row button selected the row.
- Pinned by `test_list_table_js_row_keys_leave_controls_alone` in `tests/list_table_js_test.php`.

Related: docs/memory/ui/list-quick-edit-keyboard.md, docs/memory/ui/list-row-names.md
