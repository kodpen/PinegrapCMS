---
name: assistant-conversations-delete
description: Step ACH4 of plans/assistant-conversations.md, its edges: an applied change's Undo and reason, the line on an outside service, a working assistant, the sweep of accounts deleted earlier, the two PRs
---

## What is this?
- The architect's answers (2026-12-27) to what ACH4 met before it was written. The step: `assistant-conversations-steps.md`; the confirm's texts: `assistant-conversations-screen.md`.

## What happens to the Undo of an applied change?
- The change stays, its card goes with the conversation and with it the 7 days of Undo. A person's own conversation is never held back by an Undo.
- The confirm counts only the changes whose Undo is still open (inside the 7 days, not undone): "3 applied changes can no longer be undone". "Delete all conversations" gives the sum.
- The change's record keeps its values and its reason on the person's own press and at a plain account deletion. An erasure empties the reason, and the assistant's summary on an applied Studio page proposal, as `core/erasure-workspace-copies.md` does for the Workspace's copies.

## What does the confirm say about an outside service?
- One line whenever a service outside the site got the text, named from the assistant's setup as the "Continue with Claude" confirm names it: what was sent there is not deleted there. Nothing on what that service keeps or for how long.

## What if the assistant is still working?
- On the person's own press the conversation is not deleted and the person is told.
- An account's deletion and an erasure are never held up by it: the request is stopped first.

## What does the sweep of accounts deleted earlier delete?
- The conversations of accounts deleted earlier, whose rows nobody can read today, without a question: the press was the account's deletion.
- It runs in the Workspace's scheduled job, a bounded number each run, until none is left. The upgrade step only counts them and says the number in its summary.
- Only where the account's row is really gone; never for an account that is closed or switched off.
- A Site Log line says how many went.

## What stays, and what goes for good?
- Stays: the token counts as bare numbers (person, assistant, day), and the notes, tasks and flows made in it, named under "Kept".
- Goes for good, not to the Recycle Bin: the files the person sent in it that nothing else uses, and every part of the conversation, also one held with an assistant that was switched off.
- The export carries the full text only in the file sent to the person's own address.

## How is it cut?
- ACH4a: Delete, `/delete`, "Delete all conversations". ACH4b after it has landed: an account's deletion, the erasure, the export, the sweep. No schema step.

Related: docs/memory/plans/assistant-conversations-steps.md, docs/memory/plans/assistant-conversations-screen.md
