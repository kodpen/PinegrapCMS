---
name: assistant-contact-values
description: Which contact values (e-mail, telephone, address, tax number, bank account) an assistant is told where others or a guest read its answer: proposals, briefs, every reading tool; the one list
---

## What is the rule?
- Architect (2026-12-27): on a road others read (channel, task, job, somebody else's talk) the assistant is told which contact fields a proposal changes, never their values; the card shows them to who may see them. The fields are e-mail, telephone, postal address, identity and tax numbers and the bank account.
- Architect (2026-12-27): the team is given those values by the reading tools: who names a record in a channel chose to bring it there. With a guest among the readers no tool gives one, and the answer ends with the own-talk sentence.
- In the asker's own talk nothing is narrower.

## Where is the list?
- `ws_contact_value_fields()` (`contact_values.php`), by kind of change; `reading` holds the names the Site API's rows give. `tests/workspace_contact_values_test.php` refuses a kind of change, or a route behind read_site, read_module and read_report, that has such a field and is not on it.
- A form's answers, a module's columns and free text go by their name and by what they look like (`ws_contact_value_called()`, `ws_contact_value_in()`).

## Who asks it for a proposal?
- `ws_change_told_to_others($row)` narrows the reply of `ws_ai_propose_change()`, a chain, `ws_ai_propose_bulk()` with its first records, and Claude's answer over the API.
- A stored card told again goes through `ws_contact_values_change_fields()` (`contact_values_card.php`): a job's follow-up brief and the second assistant's review where others read, the notes' rule always, as every reader of the notes meets it.
- There a contact field reads `{"name": "email", "change": "changed"}`, or filled or emptied. The second assistant judges it by the instruction; the follow-up never replaces such a proposal without the value, as it would be lost.
- `read_card` in a channel, and Claude's card endpoint: `ws_ai_card_told()`, the same way.

## What does a refusal say there?
- `ws_contact_values_refusal()`: an ellipsis for a value by its look, unless the refused call wrote it itself. Asked for every `propose_*` tool, the settling and writing of an answer, Claude's answer and a job's changes.
- A value with no look of its own (a city, an address that is none) is left out where the sentence is made.

## What does a guest's reading leave out?
- `ws_contact_values_read()` is asked at the one entrance of a model's tools (`ws_ai_permission_tool_run()`), in a job's brief and on Claude's record endpoint.
- `read_record`, `search_records`: the listed fields and what stands in a text (`ws_contact_values_out()`).
- `read_module`, `read_site`: the same over the API's rows (`contact_values_reads.php`). What a visitor opens stays whole, the shop's own telephone on it too; a draft, a disabled record, one in the Recycle Bin and one in a folder behind a sign-in do not (`ws_contact_values_open()`).
- `read_posts`: a post is a form's submission, so its answers go by their field and their text by its look (`ws_contact_values_post()`), live ones too.
- `list_mail`, `read_mail_conversation`: the dates, the state and the count alone. A subject somebody wrote names a customer as the sender does.
- `read_talk`, `read_card` (the asker's own talk, read from a channel after "Remember"): what stands in a text (`ws_contact_values_row()`).
- `read_report` gives sums and no contact field: as it is.
- Claude's general reads over the API that name a request with a guest among its readers: `ws_contact_values_api_rows()` for the record search and the search box's records, the mail list, a conversation and a mail. Of a mail every key stays, empty.

## What is not narrowed?
- An application's own search and card have no place they are read in: each kind asks the key's own scope for it.

Related: assistant-answer-readers.md, workspace-change-form-reply.md, model-assistant-reads-the-site.md
