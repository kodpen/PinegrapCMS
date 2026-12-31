---
name: workspace-change-applied-said
description: What a change's write has to say beside the change (warnings) is shown to the person who pressed Apply: in a channel, a task, a job's work card and the Assistant; where it is not said
module: assistant_panel
---

## Where does the person who applied a change read what its write has to say?
- `ws_change_apply()` answers `warnings`, plain sentences ("5 units went to order 1042"); `ws_ai_change_apply` carries them to the browser of who pressed, nobody else. The channel's decision holds only what `notice` says; what `told` says, a leave's bookings, the names of tags left out and an account's ways in are for the presser alone.
- A channel, a discussion, a task's Assistant part, a job's work card and its difference drawer: `changeApplied(answer, word)` in `workspace.js`, lent as a helper. The sentences are a list in the Workspace's own question dialog with OK alone, under the word that the change was applied; it stays until it is closed, and is read out as it opens (`sentences: true` of `ask()`).
- Nothing to say: the toast with the word; an empty word (the work card, which draws itself anew) says nothing.
- The Assistant's column and the Studio: on the applied card, under its line, as a list. `ws_talk_card_said()` puts `said` on the card of the press, without what the card says already (choices, what was found, ways in). "Apply all" puts each card's own on it. The page keeps it by the change (`heard` in `pg_assistant_cards.js`), so a redraw does not lose it; a reload does.
- A chain says its own (`pg_assistant_chain.js`).

## What does an approver read of a change written for another person?
- Architect (2026-12-31): a sentence an application says is given with the right of who reads it. Until each kind of sentence asks its reader's right, the rough rule: who approved a change written for another person gets one general line, the same whether the write said something or not, on the screen (a toast), in the answer and in the API's. No number, name, document number or link.
- `ws_assist_decide_apply()` does it for every approval: `ws_assist_decided_keep()` keeps the sentences in the change's `snapshot` (`said`), `ws_assist_decided_said()` puts the line in their place. For the Site keeper, which is no person, the line names nobody.
- The person the job runs for reads them whole under the change in the job's row (`ws_assist_decided_kept()`, that reader's jobs alone), while it stands applied. A bulk change keeps none.
- Undo writes with the rights of who pressed and answers no sentences.

## What of a leave with bookings?
- The bookings' sentence is in `warnings` and in `bookings` (text, label, url). Alone, it is the calendar's notice with its link ([[leave-names-bookings]]); beside other sentences it is a line of the list, with the link.

## Where is it not said?
- "Approve all" on a job's work card: `ws_assist_decide_all()` answers counts only. The decisions still hold each `notice`.
- One row applied alone on a card of work (`ws_bulk_work_apply_row()`): the row's mark tells its outcome.
- A change applied with nobody pressing (a standing permission, a leave given for the job, an application's tier): there is no answer to show; the decision holds `notice`.
- "Allow for good" is a press, so it says them.

## A new place that applies a card?
- Call `changeApplied()` (or draw the Assistant's card); never read `bookings` alone. Text goes in with `textContent`.

## Which symptom did it fix?
- In a channel only "The change was applied and kept among the decisions." appeared, though the answer held sentences (#23901, #23914).

Tests: `tests/workspace_change_applied_said_test.php`, `tests/assistant_card_press_test.php`.

Related: docs/memory/workspace/workspace-change-overview.md, docs/memory/workspace/leave-bookings-other-ways.md, docs/memory/ui/assistant-panel-cards-all.md
