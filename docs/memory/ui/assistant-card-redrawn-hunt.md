---
name: assistant-card-redrawn-hunt
description: Bug hunt of the dashboard's Assistant card as drawn again (ASC1-ASC3) and the column it opens: what was fixed, what read clean, what was not tried
---

## What did the hunt fix (#24403)?
- A question asked from the dashboard card stood folded in the column: `rows()` in `pg_assistant_talk.js` leaves it open.
- "Ask about it" wiped the words already typed in the card: `boxAbout()` in `pg_dash_cards_assistant.js` keeps them.
- A question sent from the card drew the column anew and its half-written line was gone: `keepBox()` keeps it.
- Several files dropped on the column's box: one goes with a line, and the person is now told so (`takeFile(file, others)`, word `one_file`).
- The newest answer slid under the box when a file chip, a reply or "Watching this screen" took room: `holdFoot()` watches the talk's own height.
- The column's field stood at two lines however much was written: `field-sizing: content`, up to its `max-height`.
- A choice with a very long word pushed the question card's rows out of the card: `.ws-poll-options` has one `minmax(0, 1fr)` column, so a chat poll has it too.

## What ran clean?
- With a stand-in for the model: long, rich, refused and half answers, 503, allowance used up, a slow answer with a reload and a second tab, offline, a lost answer, double Enter.
- Files of taken and refused kinds; people without the right to what a tag names see "deleted record" or "hidden".
- "Give a job" without a channel and with a public one; a new product's change card drawn in the answer.

## What was not tried?
- The keyboard alone, no model set up, going back to an earlier talk, a talk of hundreds of lines, answering a question card, applying a change, a failed save, other screens that open the column.
- A picture pasted into the column's box is not taken: there is no paste handler, which is a feature and not a fault.

Related: docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/ui/dashboard-v2-ai-card-box.md, docs/memory/ui/assistant-panel.md
