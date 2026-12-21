---
name: pinegrap-ai-claude-parity-steps-5
description: Steps PP15-PP19 of plans/pinegrap-ai-claude-parity.md: an assistant reads back what it made in a talk, a record dropped into the writing box, Claude's missing halves of the talk tools, Think deeply
---

## What does PP15 change?
- Owner (2026-12-21, `workflow/decisions-made-product-272.md`): asked to publish the article it had just written, Pinegrap AI answered that the text was not in the talk. A document lives only in the request's work file (`workspace/assistant-result-cards.md`); a later request is told its card's title and first rows (`workspace/assistant-talk-told.md`).
- The told block names each card of a turn with a handle. `read_card` (handle; `ai_cards.php`) gives the whole: a document's text, a draft flow's boxes, a proposal's values, a picture's file. Only cards of the asker's own talk, since its last New conversation.
- Claude: `GET /workspace/claude/requests/{id}/talk/cards/{handle}`, named in its brief beside the talk route.
- With PP13 the document becomes a draft post without being written again.
- About 500 lines; no schema.

## What does PP16 change?
- A record is dragged into a talk's writing box (the panel's Assistant column, the Workspace talk, a channel's box): the drop puts the record's tag chip at the caret, the chip the "#" list puts there. The line then carries the tag as it does today; either assistant reads the record with the asker's rights and may act on it.
- A row or card that may be dragged carries its tag (`data-pg-ref`); the drag sets a type of its own beside plain text, so a drop elsewhere does nothing new. While such a drag is over the page the writing box shows the look's drop state with "Drop to talk about it".
- First the Workspace's own things: a note, a task (list row and board card; the board's own drop places keep working), a plan item, a flow, a message.
- No drag on a touch screen and none needed by keyboard: the "#" list stays the other road, and each such row's menu gains "Ask the assistant" which opens the column with the chip set.
- Screen check on a sandbox. About 800 lines; no schema.

## What does PP17 change?
- The panel's lists get the same tag and menu item: products, orders, customers, pages (the Pages window's rows), form records, files; one PR a family of screens where over 1,000 lines.
- A kind `ws_ref_types()` cannot tag yet is added there first (PP3).

## What does PP18 change?
- Claude's halves of what only Pinegrap AI has today: a document (`write_document`), the work list under an answer, the link buttons. Each as a route of Claude's key and its line in Claude's brief; the cards drawn by the same code.
- After PP1, whose register lists them. About 600 lines; no schema.

## What does PP19 change?
- Owner (2026-12-21, agent channel message 4844): "birde derin düşün düğmesi olursa iyi olur".
- The writing box of the panel's Assistant column and of the Workspace talk gains an icon toggle "Think deeply" beside the assistant chooser, copied from the look's icon toggle: off by default, kept for the talk until pressed again. Its tip says an answer takes longer and uses more of the day's allowance.
- A line sent while it is on carries the mark with its request, kept where the request's other marks are.
- Pinegrap AI: the gateway call names the mark beside the job; the gateway turns thinking on and keeps Haiku 5.5 (owner 2026-12-21, `workflow/decisions-made-product-274.md`); the gateway is changed outside this repository.
- A model assistant with its own key: the provider's thinking parameter where `workspace/model-assistants.md` names one; elsewhere the toggle is disabled with a tip.
- Claude and an app agent: the brief says the person asked for deep thought.
- The answer's foot says "Thought deeply". Any time. About 500 lines; no schema.
