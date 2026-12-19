---
name: system-styles-hunt
description: Bug hunt of the System Styles screens (add, edit, list, View Source) and their save and delete (2026-12-18): a name cut by the column, Delete of a classic style, what read clean, what is left
module: designer
---

## What was fixed?
- A design's name over 100 characters: style.style_name holds 100 and MySQL cuts a longer value without an error. The editor's save checked the whole name, then stored a cut one; a page name of 100 characters taken by another design became "Name [2]" in the check and the same name again once cut.
- The save now cleans and fits the name first and the end of the name makes room for " [n]" (`pg_design_name_variant()` on `pg_designer_design_name_clean()`, as the list's rename). Test: `tests/design_name_test.php`.
- The editor's Delete on a classic style opened to be moved (`edit_system_style.php?classic=1`) deleted the classic style and sent every page naming it to the Recycle Bin; the list refused the same. `pg_designer_delete_design()` now refuses a row that is not `visual_designer` ("Only designs made in the Page Design Studio can be deleted here."), and the editor shows no Delete for a classic open. Its refusal page has "Go back".
- View Source's failed save printed an untranslated "Query failed.".

## What was read and found clean?
- Gates: add needs designer; edit and the home let a content-level operator in (`pg_designer_access()`), the save writes the style row only for a full designer and refuses a converting save below it; View Source is designer only. Every POST checks the token; delete checks role 3's delete right and open editors.
- Request values: ids and `send_to` single values, `?template`, `?framework`, `?look`, `?palette`, `?answers` read through key functions that take only text; a missing, zero or array id ends on "Record not found." (404).
- Names: a typed name taken by another style is refused; a derived one takes the next free " [n]"; two tabs with one page name are refused before anything is written.
- Escaping on the home cards, page chips, delete confirmation and View Source summary; the home list is one unpaged list ordered by last change, filtered in the browser.

## What is left?
- The save's form-post fallback (no `ajax`) adds its warnings to the edit form and then removes the form, so they are lost; the editor always saves with `ajax=1`, so no screen shows it.
- After the editor's Delete the browser goes to the Page Design Studio even when it was opened from Pages (`send_to` is posted, not read).
- View Source can write a visual design's head code while the design is open in the editor; the editor's next save writes back the head its Settings hold.
