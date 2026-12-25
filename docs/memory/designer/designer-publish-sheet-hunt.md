---
name: designer-publish-sheet-hunt
description: Bug hunt of the designer's Publish sheet after PE1-PE4 (#15299): what was fixed, what read clean on the sandbox, what was left
---

## What did the hunt fix?
- The result listed every page of the design as on the site after one changed page was published (`designer-publish-sheet.md`).
- The first publish of a new design lost its result when the editor moved to the edit address; the success line and "View page" are carried now.
- "Back to Publish" and "Try again" flashed the pick view while the page was checked again (`designer-publish-sheet-suggestions.md`).
- "1 pages to publish" in the head's counting line (`designer-publish-sheet-pick-view.md`).

## What read clean?
- On a sandbox at 1,440 and 390 px (the sheet is always drawn dark): a new design, a design of 12 pages with nothing changed (the fold opens), one changed page, a blocking page with "Publish anyway".
- The suggestions view with its groups, "Make it the H1" with the second heading chosen (one undo step, "Undo"), "Show me" and its card, Back to Publish, the one-page result with "Copy link" and "View page".
- A failed save (the pick view back with the error toast), a check whose server calls failed (the group's dashed note and "Try again").
- `plan()`, `defaults()`, held rows and versions in `outcome()` read clean in code.

## What was left?
- A page-level finding's "Show me" opens Page Settings on its Page pane whatever the finding (an a11y landmark, a description): a choice of the drawing, not a fault.
- A new design cannot be saved before its page has a name ("Page name is required."): the save's rule. The sheet asks for the name since #18324 (`designer-publish-sheet-name-field.md`).

Related: docs/memory/designer/designer-publish-overview.md
