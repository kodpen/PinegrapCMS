---
name: decisions-made-product-149
description: Decisions made, product part 149 (2026-12-02): the panel's confirm of a delete that cannot be undone opens with the focus on Cancel; Return closes it and deletes nothing
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-148.md`.

## What does Return do in the confirm of a delete that cannot be undone? (owner, 2026-12-02, agent channel poll 31, message 437)
- Before: the panel's confirm (`pgConfirm()`, `assets/js/backend.src.js`) put the focus on its confirm button when shown, whatever it asked. Return deleted at once, and Return held a moment too long on a list's Delete answered the confirm as it opened.
- How it came up: the bug hunt of the panel by keyboard, #12933, which left it as a behaviour question.
- The question, with the ways offered: the focus on Cancel; as it is.
- Owner: "Odak İptal'de açılsın".
- Decided: the confirm of a delete that cannot be undone opens with the focus on Cancel. Return closes it and nothing is deleted; a click on the delete button, or Tab and then Return, deletes.
- Architect (2026-12-02): the mark of such a confirm is its `danger` variant, the rose button; the other variants (`primary`, `warning`, `success`) keep the focus on their button. A caller that draws something harmless as danger gets its right variant.
- Not changed: confirms that delete nothing. The File Manager's delete window is its own (`view_folders.php`): a files-only move to the Recycle Bin keeps the focus on its button and Return confirms, as it can be undone (`decisions-made-product-135.md`).
- Running sites: nothing stored changes.
- Work: a small fix with no plan file (agent channel message 440), which writes the rule into `ui/dialog-focus-on-open.md` and corrects `workflow/bug-hunt-areas-keyboard.md`.

Related: docs/memory/workflow/decisions-made-product-148.md, docs/memory/ui/dialog-focus-on-open.md, docs/memory/ui/explorer-bin-confirm-word.md, docs/memory/workflow/bug-hunt-areas-keyboard.md
