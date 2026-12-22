---
name: template-screen-long-names
description: Channel template screen on a phone: the "After these tasks" toggles end a long name in an ellipsis, a card in a writing box wraps its name (#17914)
---

## How are the earlier tasks drawn under "After these tasks"?
- As toggles on look A's quiet button: `pg-button pg-button-quiet pg-button-sm max-w-100` with `aria-pressed`, the name in a `text-truncate` span and whole in the button's `title` (`taskRow()` in `workspace_templates.js`). A name can hold 255 characters, so it is cut to one line instead of wrapped; the task's own row above holds it too.
- `.pg-button` has a fixed height and `white-space: nowrap`: a label that may be longer than its card needs both the maximum width on the button and the truncating span inside it.
- Symptom fixed (#17914): the old pills had no maximum width, so one long name made the page 408 px wide on a 390 px phone, and wider than a 1440 px window with a 255-character name.

## How does a card in a writing box take a long name?
- `.ws-rich-block-text > b` wraps (`white-space: normal`, `overflow-wrap: anywhere`); the card itself is `nowrap`. The card's `title` says how to edit it, not its name, so the name is never cut.
- Symptom fixed: "Photo shoot schedule · Table · 4 columns, 5 rows" ran under the card's remove button and made the Pinned message box scroll sideways on a phone. The rule serves every writing box: messages, notes and templates.

Related: docs/memory/workspace/message-parts-narrow-column.md, docs/memory/workspace/record-name-inside-line.md, docs/memory/ui/look-new-parts.md
