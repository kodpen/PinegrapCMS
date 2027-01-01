---
name: workspace-change-applied-said
description: What a change's write has to say beside the change (warnings) is shown to the person who pressed Apply: in a channel, a task, a job's work card and the Assistant; where it is not said
module: assistant_panel
---

## Where does the person who applied a change read what its write has to say?
- `ws_change_apply()` answers `warnings`, plain sentences ("5 units went to order 1042"). Who may read which, on the card too, and what is given in its place: [[workspace-change-said-by-right]]. No decision holds them; those posted before #23938 stay as they are.
- A channel, a discussion, a task's Assistant part, a job's work card and its difference drawer: `changeApplied(answer, word)` in `workspace.js`, lent as a helper. The sentences are a list in the Workspace's own question dialog with OK alone, under the word that the change was applied; it stays until it is closed, and is read out as it opens (`sentences: true` of `ask()`). Undo says its own the same way.
- Nothing to say: the toast with the word; an empty word (the work card, which draws itself anew) says nothing. A general line alone is a toast on the work card.
- After it the card keeps them, under its line: in the channel, on the job's row, in the Assistant and the Studio. A talk's press puts `said` on the card (`ws_talk_card_said()`) without what the card says already (choices, what was found, ways in); "Apply all" puts each card's own on it.
- A chain says its own (`pg_assistant_chain.js`): under each step what applying it said, also after the page is loaded again (`assistant-chain-card.md`).

## What of a leave with bookings?
- The bookings' sentence is in `warnings` and in `bookings` (text, label, url). Alone, it is the calendar's notice with its link ([[leave-names-bookings]]); beside other sentences it is a line of the list, with the link.

## Where is it not said?
- "Approve all" on a job's work card: `ws_assist_decide_all()` answers counts only; each row has its sentences.
- One row applied alone on a card of work (`ws_bulk_work_apply_row()`): the row's mark tells its outcome.
- A change applied with nobody pressing (a standing permission, a leave given for the job, an application's tier): there is no answer to show; the card has them.
- "Allow for good" is a press, so it says them.

## A new place that applies a card?
- Call `changeApplied()` (or draw the Assistant's card); never read `bookings` alone. Text goes in with `textContent`.

## Which symptom did it fix?
- In a channel only "The change was applied and kept among the decisions." appeared, though the answer held sentences (#23901, #23914).

Tests: `tests/workspace_change_applied_said_test.php`, `tests/assistant_card_press_test.php`.

Related: docs/memory/workspace/workspace-change-overview.md, docs/memory/workspace/leave-bookings-other-ways.md, docs/memory/ui/assistant-panel-cards-all.md
