---
name: bug-hunt-areas-style-list-edit
description: The bug hunt of the All Page Styles list quick edit (2026-12-06, #14155): the Last Modified sort after a save and the empty collection cell fixed, what was read clean
module: style_list_edit
---

## Which area was hunted?
- The All Page Styles list (`view_styles.php`) and its quick edit, `includes/fn/style_list_edit.php`, with the custom style screen's shared check and save (`includes/forms/custom_style_form.php`). The rules: `ui/list-table-quick-edit-styles.md`.

## What did it fix?
- After a quick edit the Last Modified cell showed the new time but kept its old sort value, so a re-sort by Last Modified (the list's default, sorted in the browser) put the edited row where its old stamp was. `pg_style_quick_saved()` now gives each redrawn cell's `data-pg-sort-value` as the answer's `sort`.
- A collection stored empty (an old save) was drawn as an empty Collection cell while its field opened as A and the edit screen and the site read it as A; the cell now draws the value the field opens with.
- Tests: `tests/style_list_edit_test.php`.

## What was read clean?
- Which rows are fields: only `style_type = 'custom'`; a system style's row is text and the write refuses it; visual designs are not in the list.
- The write: the post is built from the stored row plus the one change, so the code and the social networking position are written back as stored; a change made elsewhere meanwhile is kept; a pick list value outside its list falls back like the screen.
- The name: trimmed, required, 100 characters (`mb_strlen`, as the screen), unique over every style including visual designs, the unchanged name not checked, a case-only rename refused when another style holds it.
- A row deleted meanwhile answers "Record not found."; the rights are role `<= 1`, answered as JSON before the screen's access check, with the token.
- The counts and the theme do not change with an edit, so the answer does not redraw them.

## What was left open?
- Nothing.
