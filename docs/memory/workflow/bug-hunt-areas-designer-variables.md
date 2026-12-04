---
name: bug-hunt-areas-designer-variables
description: Second bug hunt in design variables (2026-12-04, PR #13126): five faults fixed in Clean up, reset, paste and new keys; what was read clean and left
---

## Which area was it?
- `[plan:designer-variables]` DV1 to DV6 after the first hunt (`bug-hunt-areas-design-variables.md`): `includes/fn/design_variables.php`, the variables file in `design_themes.php`, the part `variables`, the Options binding in `style_designer.src.js`, the paste and drop paths, and Clean up's variables and files lists (`design_cleanup_list.php`).

## What was fixed?
- Clean up of one design listed another design's `design-variables-<id>.css` as an unused file; Remove sent it to the Recycle Bin and that design lost its variables. Every design's variables file is now skipped (`pg_design_variables_file_is()`).
- Clean up's Variables list was always empty: the text-file scan read the variables file, which declares every own variable. Variables files are no longer read as references.
- "Back to the look and palette" dropped the page transition from the model, so the next Save removed it.
- An element bound to a built-in variable, pasted or dropped into a design without a variables file, showed no value: the design now gets its variables as a binding gives them.
- "Add a colour" / "Add a size" reused the key of a removed own variable that elements still read, so they took the new value silently.
- Tests: `tests/design_cleanup_list_test.php`, `tests/design_variables_tab_test.php`, `tests/designer_options_variables_test.php`.

## What was read and found clean?
- The CSS output's escaping (values checked by kind, names only in the head's JSON with `/` escaped), light and dark blocks, rebase on a new look or palette, the save path in `designer_screen.php`, Detach's value of the moment, the Design Tokens import of own keys.

## What was left?
- An own variable's new name reaches the Options chip only when a variable list opens (`_sdVarNames` is filled by `pick`).
- A pasted element bound to another design's own variable shows no value; carrying the definition along with the copy would need a decision on the clipboard's content.
- A variable change in the tab is not an undo step, as a look or palette change is not.
