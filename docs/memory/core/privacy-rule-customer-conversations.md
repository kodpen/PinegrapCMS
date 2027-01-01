---
name: privacy-rule-customer-conversations
description: The retention rule "Customer conversations" (off, 2 years; e-mail, SMS, WhatsApp to tick), what it picks, deletes and leaves, its dry run and Site Log line
module: privacy_mail_conversations
---

## What does the rule pick?
- `conversations` in `pg_privacy_rules_catalogue()`: every mailbox's conversations of the ticked kinds (`kinds` in the rule's setting: `mail`, `sms`, `whatsapp`; none ticked at first, on with none ticked is refused), whose last message, theirs or ours, is older than the period (2 years, 1-20).
- The kind is the mailbox's transport; of a removed mailbox no number is e-mail, a Meta id (`wamid.`) WhatsApp, else SMS (`pg_privacy_mail_conversation_kind_sql()`).
- Left alone whole: a conversation with an answer queued or scheduled, a draft written inside the period, or a reminder or plan dated in it or ahead.
- Another tick loses the yes, as another period does.

## What goes?
- `pg_privacy_mail_conversations_erase()`: the messages with name, address or number and subject, the files, unsent drafts, the `.eml` copies, delivery failures, reads, reminders, the unasked Pinegrap AI suggestion, the words of prepared replies, the line in the customer's channels, a recording's transcript, the copy of any of these in a forward (in practice the suggestion: `ws_forward_pick()` takes no customer mail and no answer to one). A forward of a team note stays.
- One transaction a conversation, its own row last: a pass cut off, or a failed query, leaves it whole for the next one (its files are found only through its messages).

## What stays?
- The card, in its channel, with one line saying a retention rule deleted the conversation (`sender_kind = 'mail'`, `sender_id = 0`; `ws_mail_card_html()`), no name and no subject. The team's notes under it.
- A task made from a message keeps its text; an assistant's answer somebody asked for may quote the customer. The rule's help says both and the dry run counts them.
- A file used elsewhere: held by a record or shown in a text (`pg_record_files_named()`, `_pg_privacy_own_note_file_shown()`), tagged in a task, note or message, moved out of the channels' folders, or an accounting document's own (`files.erp_doc_type`).
- Contacts, orders, order documents, invoices, accounting records: the rule writes none of their tables (a test lists every table it writes).

## What do the dry run and the log say?
- Dry run: how many of each ticked kind, over all it would take; then the tasks and answers that stay (`pg_privacy_mail_conversations_kept()`).
- A finished run writes one audit line with `kinds` and, when any went, one Site Log line: the counts by kind, nobody's name, address or subject. The general job's own line ("applied the retention rules to … record(s)") leaves these out.

## Does an erasure use it?
- No: a person's erasure leaves the conversation in place (poll 555). The registry entry `ws_mail_conversations` is found by `mail_conversation_ids`, which only the rule fills; with none it loads nothing. It carries the `last` mark, as every rule's own row does.
- `whatsapp_inbox` is no part of it: its two years are fixed (`platform/whatsapp-webhook-events.md`) and "How long we keep data" shows them.

## Tests?
- `tests/privacy_mail_conversations_test.php`, `privacy_retention_test.php`, `privacy_retention_overview_test.php`.

Related: [[privacy-retention-rules]], [[privacy-rule-site-chats]], [[privacy-rules-card]]
