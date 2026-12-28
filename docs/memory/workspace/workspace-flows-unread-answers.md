---
name: workspace-flows-unread-answers
description: A flow box that writes an assistant's answer where outsiders may read it: the check before turn-on names it, a person alone turns it on, a Site keeper duty refuses it
---

## What is named?
- A box that writes a kind of the `waits` list of `ws_outside_texts_kinds()` with the answer of an Ask Pinegrap AI, Ask an agent or Complete with an assistant box among its values: warning `unread_answer` on that box, in the check before turn-on, in the API's answers and on the card of a flow an assistant drew. `includes/workspace/flow_unread_answers.php`.
- It stops no person: the wiring is the choice of the person who runs the flow (`decisions-made-workspace-7.md`). The line says that nobody reads the text before it is published unless an approval box asks first, and that the text can follow words the assistant has read.
- A kind under the list's key `team` (read by the team alone) is not named.

## Which box writes which kind?
- `ws_flow_unread_writers()`: Post a message, Ask for a check-in, Send a summary of counts, Ask an agent (its question stands in the channel): `channel_message`. A task's title: `task`. Ask for approval: `approval`. Add or change a row: `table_row`. Write a post: `page_new`, only with "Publish without asking" on. A change box: the kind and fields in its settings.
- `ws_flow_unread_others()`: the boxes left out, each with its reason: mails, SMS and WhatsApp go to people the box names, a notice stays in the team, a webhook and an MCP tool are calls.
- A new box with texts stands in one of the two, a new kind of the list is read by itself; `tests/workspace_flow_unread_answers_test.php` is red until then.
- A run fills a change box's record number alone, not its fields, so a change box is named by the rule before a run could write such a value.
- A task's title is named whichever channel it goes to: the check does not know who reads the channel.

## How is an answer followed?
- Back through value boxes, For each and its End box, and a variable (every box that sets one of that name). A number, `outcome` and `status` are not the assistant's words.

## Who turns such a flow on?
- A person, in the panel or from their team devices session. An application key or an OAuth connection gets 403 `flow_needs_person` from publish (the draft counts), resume (the version kept) and the apply of a proposal; a caller who may not edit the flow gets the route's own refusal.
- An assistant's proposal (`flow_state`, `live`) says the line on its card and always waits for the press: no tier, leave for the conversation or job applies it (`ws_flow_unread_turned_on()`). A change box or a scheduled action that would turn such a flow on fails with the same sentence.
- Such a wiring added to a flow that is on stays in the draft until a person publishes it.
- A duty of the Site keeper: `ws_site_keeper_duty_write()` refuses it before anything is saved.

Related: docs/memory/workspace/job-outside-words-kinds.md, docs/memory/workspace/workspace-flows-catalogue.md, docs/memory/workspace/site-keeper-duties.md
