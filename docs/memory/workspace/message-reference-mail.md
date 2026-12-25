---
name: message-reference-mail
description: The tag of an e-mail's card (<#message:N>) reads as its subject, sender, mailbox and time for a reader of its channel; how Pinegrap AI names e-mails; the <<<message N>>> mark
---

## How does the tag of an e-mail read?
- `<#message:N>` where N is the card of an e-mail conversation (`ws_mail_conversations.message_id`): label the conversation's subject, one line, cut to `WS_MESSAGE_REF_SUBJECT` (60) letters, "(no subject)" without one; meta sender · mailbox · time (the channel where the mailbox is gone); icon `bi-envelope`; `message.mail` true and `message.place` the mailbox (`ws_message_ref_mail()`, `ws_message_ref_subject()`).
- Every other message keeps "Message #N": a later mail of the conversation, its files, a WhatsApp or SMS conversation (it has no subject).
- The mails are read only for messages the reader was found to read (`ws_message_refs_resolve()`); hidden and deleted ones keep the number and their sentence.
- The label is the ref's own `label`, so every door that names a tag says it for its reader: the chip and its hover title, the names the writing box shows, `ws_plain_text()` (notices, push, the API's `text`), the exports, `ws_ai_text()`. A text kept for other readers must use the neutral words or `ws_message_refs_as_numbers()`, never a label.
- A subject is written outside the team: a tag typed in it (`<#order:7>`) is shown as `‹#order:7›`, so it never becomes a tag of the text it is put in.
- The box says "Message #N" for a tag just picked or pasted, until the message is sent: the browser has no subject then.
- The card (`messageRefHead()`) names the sender, the mailbox and the time; the e-mail's own card under it begins with the whole subject.

## How does Pinegrap AI name an e-mail?
- By that tag: `list_mail` and `read_mail_conversation` give it as `card` and note it as seen. Both tools' text carries `ws_mail_ai_naming_rule()`: name an e-mail by its card tag and say who sent it; many of one sort are one group with a count and its senders; never an id in a sentence.
- Before, only `read_mail_conversation` gave the tag, drawn as "Message #N", and lists named conversations by their ids.

## What is a `<<<message N>>>` mark?
- A model copies the mark of the blocks its data stands in (`pg_ai_data_block()`). `ws_message_ref_marks_as_tags()`, called by `ws_ai_clean()`, makes it `<#message:N>` before the answer is stored, closed by two or three brackets. `ws_ai_deliver()` cleans every answer, so each kind of request passes it.

## Tests?
- `tests/workspace_message_ref_mail_test.php`, `workspace_message_ref_js_test.php`, `workspace_ai_mail_tools_test.php`.

Related: message-reference-tag.md, pinegrap-ai-mail-state.md, tags-neutral-in-shared-texts.md
