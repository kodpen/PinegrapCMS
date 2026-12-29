---
name: bulk-cards-unread-hunt
description: Bug hunt of the bulk cards not read before (reach, product files and lines, variant sets) and of the Undo of a bulk card: what was tried, mended, read clean and left (#23520)
---

## What did the hunt mend? (#23520)
- A value given for each record was written over what a person wrote after the proposal; it is left and named (`workspace-bulk-update-rules.md`).
- Records of a card deleted before Apply were in no count: 3 on the card, 2 told.
- Undo put a made task in the Recycle Bin with another person's notes on it; it stays, with who worked on it (`undo-new-task-note-event.md`).
- Lists of products (`workspace-bulk-sources.md`): "Name" beside "SKU" lost one of the two; a list with no header said its first product was not read; a list over 200,000 characters lost its last rows unsaid.

## What was tried and found right?
On a sandbox (confirmed 1, 2026-12-29), the cards written through the functions the assistant's tools call:
- Undo of task updates (title, text, status, priority, dates, people, estimate, checklist, reminder, links, blocked by) and of plan item updates: every value back as it was. A record edited or deleted since is kept with its reason; a second press and another person are refused.
- 45 stock and price changes over two steps: counts, percent rounding and price history right; the same record twice is written once.
- 23 products made from one card: the same rows, log and stock history as one made alone.
- Variant sets: a name taken since fails that set alone and names it, the others are made with their stock.
- Rights taken away after the proposal, and another person's Apply: refused, the card stays waiting.

## What is no fault here?
- A bulk change of products, sets and records has no Undo; only tasks, plan items and mail state have.
- A card for all, a group or a search takes what it reaches at Apply.

## What was not tried?
- Texts Pinegrap AI writes: no key. A run killed in the middle, Undo of labels and of a board column, and Undo by a person who may change only some of the rows were tried afterwards: read-not-tried-hunt.md.

Related: assistant-bulk-cards-hunt.md, assistant-bulk-work.md
