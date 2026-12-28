---
name: flow-record-title-word
description: What {{record_title}} reads in a flow when its owner may not read the record or it has no name (#22505): the kind's own word, the same for withheld, gone and absent
---

## What does {{record_title}} read when the name is withheld?
- The kind's own word in the job's language, "a contact", "an order", "a form": `ws_events_title_word()` (watch.php), the words of `ws_tag_neutral_label()` ([[tags-neutral-in-shared-texts]]). Before, it was '' and a task was titled " no longer wants our messages: check the lists".
- It depends on the event and the kind alone, never on the record: a contact withheld, one deleted since and an event that found no contact (a WhatsApp number nobody has) all read "a contact", so the word tells the owner nothing about which it is.
- A failed run reads "a flow", a settled request "an approval request", an e-mail or message "a message": there the title is not the name of the tagged record (the channel).
- Empty still: an event about no record (a campaign sent, a day closed, a short shift), and a run no event started.

## And a record that has no name?
- A record its owner reads keeps the label `ws_refs_resolve()` gives it (a contact without a name is "Contact"). Only an empty label (a calendar event without a name, an e-mail without a subject) takes the word.

## Where is the capital letter put?
- `ws_scheduled_fill()` writes the word with a capital where it opens the text, a line or a sentence (`ws_events_title_opening()`, the Turkish i included). A record's real name is never touched.

## What else reads the value?
- Every text `ws_scheduled_fill()` fills: task, post, notice, e-mail, SMS, WhatsApp, webhook, approval, digest, report. No condition, value box or assistant job reads it: they read `{{trigger.…}}` and `{{node.…}}`, which stay empty when withheld.
- `{{customer}}`, `{{record_link}}`, `{{record_status}}` and `{{amount}}` stay empty when withheld.
- Tests: `tests/workspace_flow_record_title_word_test.php`.
