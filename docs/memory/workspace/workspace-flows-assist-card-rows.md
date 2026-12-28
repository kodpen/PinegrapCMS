---
name: workspace-flows-assist-card-rows
description: Work card of an assistant's job names everything Approve all decides: a row for a change without an item, a page's publishing said on its row, the listed ids sent
---

## Does the card name everything "Approve all" decides?
- Yes. Rows are drawn from the job's items, and a change no item shows gets its own row after them (`ws_assist_card_unlisted()`): a new page's publishing, stored while the page is made, or a proposal on the record a stopped job still had in hand. Before, such a change was counted and approved without a row.
- `ws_assist_card_named()` gives those rows the record's name and a page's address, by the reader's right on the record; else "A record".
- A row whose yes publishes a page says so first (`ws_assist_card_goes_live()`): "Approving puts it on the site.", and a new page that asks to be published says that too.
- "Approve all" sends the ids of the rows that had an Approve button (`listed`); a proposal added since waits for its own yes. The assistant's talk needs none of this: its "Apply all" decides the cards it draws.

## When can a button be pressed again?
- Every button waits while its request runs. After a refusal or a failed request (offline, an error of the server) it is given back at once (`send()` in `workspace_assist.js`). After success it stays off until the card is drawn anew.
- "Undo this run", "Approve all" and "Dismiss all" answer `ok` also when nothing or only a part was done (`failed`, `left`, `done` 0). Such a card may not have changed, so it is not drawn anew: its buttons are given back too, as "Undo this run" in the run's window is (`assistUndoRun()` in `workspace_flow.js`). Before (#22851) both undo buttons stayed off until a reload.

## What was tried?
- Sandbox, 1440 and 390 px, Turkish and English (confirmed 1, 2026-12-28): a job made a page as a draft and its publishing waited; the row stood on the card, the page answered 302 before "Approve all" and 200 after it.

Tests: `tests/workspace_flow_assist_card_test.php`, `tests/workspace_assist_card_buttons_test.php`.
Related: docs/memory/workspace/workspace-flows-assist-card.md, docs/memory/workspace/workspace-flows-assist-page-new.md
