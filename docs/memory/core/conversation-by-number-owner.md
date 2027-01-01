---
name: conversation-by-number-owner
description: Whose a Workspace SMS or WhatsApp conversation found by a phone number is in a personal data request; the name it came in under, what is counted and said, what it costs
module: privacy_number_talks
---

## Whose is a conversation found by a phone number?
- Architect (2026-12-31): its contact's or account's while that one exists, as every record found by a number (`tied-record-goes-by-owner.md`). The number does not take it for somebody else; it is counted (#23961).
- One without a contact goes by the rule of the WhatsApp profile name (`number-names-counted.md`): a name that is none of the person's makes the number shared, and the conversation waits for the tick. An SMS conversation carries no name.
- The name on a conversation of the person's contact is one of their profile names, on another number too.
- Architect (2026-12-31): one whose contact was deleted or merged away, and one an earlier holder of the contact's number left, has no living owner. It is read as one without a contact, by the same functions. Reason: a tick is cheap beside giving out somebody else's conversation.
- A caller that cannot ask (the passive contacts rule) leaves such a doubtful one and counts it, as the other records.
- A number of one person alone, with no other name on it: all of its conversations, no question.

## What of a conversation two people wrote in?
- Architect (2026-12-31): it is not split, it goes whole with its contact's owner. One number is one WhatsApp account, so whoever holds that phone sees the whole exchange anyway.
- The screen says it in one line. It is read from the names on the received messages: two or more, one of them neither the person's name nor one of a message tied to their contact (`pg_privacy_talks_mixed()`). Somebody who changed their nickname can be counted too, so the line says "probably".

## The conversation and the raw WhatsApp row?
- Two records, and each goes by its own contact. Known limit (architect, 2026-12-31): a raw row without a contact goes by its profile name, while its copy in a conversation stays with the conversation's owner.

## What is counted, and where is it said?
- `found['talks']`: `others` (another contact's or account's), `ids` (the person's), `names`. `pg_privacy_talks_said()` makes the lines for Personal data export, Personal data erasure and a request's Answer tab.
- `others` is in `left` of the audit line of an erasure and of the passive contacts rule. It does not mark the number; a conversation that waits for the tick does.
- An erasure leaves every conversation in place (`privacy-rule-customer-conversations.md`); its count of those that stay follows the same rule.

## What stays by the address?
- E-mail conversations: `by_address` in `pg_privacy_address_owners()` names the column `customer_email`, so the address alone takes them and the number does not.

## How fast is it?
- 100,000 contacts, texts, WhatsApp messages, conversations and conversation messages each (MariaDB 10.11), median: finding a person 68 ms, the copy with it 131 ms, the passive contacts rule 116 ms a contact in a dry run. (confirmed 1, 2026-12-31)
- A number a conversation makes shared: 31 ms to find, 68 ms with the copy, 68 ms a contact, as nobody has to be looked for among the contacts. (confirmed 1, 2026-12-31)
- Statements to find a person: 34 where the name is theirs, 35 where it is in doubt. The messages and the conversations of the person's contact are read then (two, by an index), and the look through the contacts falls away.
- The index on the number begins with the mailbox, so `pg_privacy_talk_rows()` names the mailboxes.

Tests: `tests/privacy_tied_records_test.php`, `tests/privacy_left_behind_test.php`.

Related: docs/memory/core/tied-record-goes-by-owner.md, docs/memory/core/number-names-counted.md, docs/memory/core/shared-phone-number-tick.md
