---
name: workspace-record-picker
description: The searched record field of the record drawer's new mode (saRecordPicker() in workspace.js): its keys and roles, a typed name taken or refused on Create
---

## What is it?
- `saRecordPicker(tag, id, label)` in `assets/js/workspace.js`: a search box for one record of one kind (`ws_ref_search`), with its list under it. Its only caller is `quickCreateSection()`, for an `ids` field ("Product Groups" of New product, "Parent Product Group" of New product group, "Contact" of an account). Scheduled actions draw their records on the flow canvas, not with it.

## Which keys work?
- As the address list of the mail form (`suggest()` in `workspace_mail.js`): Down and Up move and go round, Enter takes the marked row, Escape closes the list and leaves the drawer open, Down opens a closed list. The rows are `role=option`, never a Tab stop; the box is a `role=combobox` that names the marked row in `aria-activedescendant`.
- The first row is marked once something is typed. With an empty box none is, so Enter never picks a record nobody asked for. A letter typed takes the mark away until its answer is drawn: Enter cannot take a row of the word before it.

## What happens to a name typed and not chosen?
- Create asks the search for it (`box.settle()`): the one record of that very name is taken (`recordNamed()`: upper and lower case and the Turkish i read alike). Anything else stops the save with "Choose one from the list, or leave this field empty." under the field; "More fields" opens when the field stands there.
- Before (#23452) the text was dropped without a word and the product was made in no group.
- `ws_ref_search()` answers eight rows. The product group of the very name typed comes first (`rank` in `ws_record_kinds()`), or "Shoes" would stand behind eight groups whose names hold it.

Test: `tests/workspace_record_picker_test.php`. Related: docs/memory/workspace/workspace-quick-create.md
