---
name: flows-assist-box-steps-5
description: Plan flows-assist-box, steps AB11 (Site Settings card "Assistant jobs in flows", "Stop all"), AB12 (difference drawer) and AB13 (answering a question, a reply as an instruction)
---

## What does AB11 build?
- Picture: `site-card`. Read first: `workspace/workspace-assistant-settings.md`, `workspace/workspace-flows-assist-stop.md`, `flows-assist-box-steps-3.md` (the keys).
- A card "Assistant jobs in flows" in Site Settings › Assistants and agents (`includes/settings/workspace_assistants.php`, `.save.php`), a switch in its head (`on`). Rows, label then help line:
- "Highest level", "No flow goes past this": "Reads", "Proposes", "Applies (can be undone)" (`ceiling`).
- "Jobs that cannot be undone", "Deletion, price, order, invoice": a switch (`tier3`).
- "Who may build the box", "A user (role 3) never": "Managers and designers", "Designers only" (`builders`).
- "Changes a day", "All flows together" (`changes_day`). "Pinegrap AI token share", "Flows spend at most this much of the day's allowance" (`ai_share`, a percentage).
- "Content sent to outside assistants", "Claude, model assistants, app agents": "Everything the job may read", "Chosen areas" (checks of the areas, `outside_areas`), "Nothing" (`outside`). The read tools of a job whose assistant is not Pinegrap AI give only that; with "Nothing" the box's check refuses such an assistant and says why.
- "Do not touch": chips and "Edit" (AB8's add row). "Today": "3 jobs ran · 11 changes · 41,300 tokens" and "Stop all" with a confirmation: stops every queued, running and waiting job as the card's "Stop" does; what was done stays.
- `ai_share` is checked where the box checks Pinegrap AI's allowance. Tests: the save's normalize; the outside filter of a read.

## What does AB12 build?
- Picture: `difference`. Read first: `workspace/workspace-flows-assist-card.md`, `ui/` README (drawer).
- `includes/workspace/assist_diff.php` and "See the difference" on every proposal row of the card.
- Head: the record's title; kind, address, last edit; "Proposal 2 / 3" with previous and next. A tab for each changed field group with its count.
- Two columns "On the site now" and "The assistant's proposal", changed words marked (`ws_assist_diff_words()`, pure). Under them "Why:" (the change's reason), "Where it looked:" (the item's read lines of the log), "Rule followed:" (a new optional `rule` of `propose_change`, the memory entry's name).
- Foot: "Approve and apply", "Edit" (a decider changes the proposed value while it waits; kept on the change, log line `edited`, the card's row says "edited and approved"), "Dismiss", "Open the record". "Have the assistant correct it" comes with AB13.
- Read and edit with the rights of the card's row; a field the viewer may not read is not shown.
- Tests: the word diff; an edit by a decider and by another person.

## What does AB13 build?
- Picture: `card-waiting` (the row "Question", the reply and the answer under the card). Read first: `workspace/workspace-flows-assist-jobs.md`, `workspace/workspace-flows-assist-card.md`.
- `ask_question` takes up to four `choices`, shown as buttons with "Leave it". A choice or a typed answer is kept in `ws_assist_items.answer` and starts a request for that record with question and answer as data; the job works again for it. The row then reads "Answer: <choice> · applied" or what the assistant proposed.
- A decider's reply under the card while the job waits is a further instruction: a request with the open proposals and the reply; a new proposal for a record replaces the old one (dismissed, note "replaced"); the assistant's answer is written under the card. Replies of others are not read. At most 5 a job, inside the job's token budget.
- The drawer's "Have the assistant correct it" opens the reply field with the record named.
- An unanswered question still ends by the arrow "Has a question" when the decision time ends.
- Tests: the answer's request; who may reply; the replaced proposal; the cap. Sandbox: one run through the card, the drawer and a reply.
