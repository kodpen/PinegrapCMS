---
name: mail-phone-number-holder
description: Which open WhatsApp or SMS conversation a message joins when the conversation's contact no longer has the number: a new one is opened; how it is matched, the reply drawer's line
module: contact_phone_held
---

## Which open conversation does a phone message join?
- The newest one of its number that is not closed, while the conversation's contact still has the number, or while it has no contact.
- Architect (2026-12-31): when the contact no longer has the number, a new conversation is opened, whether or not another contact has the number now. The person a number was given to is mostly on nobody's contact yet.
- The earlier conversation keeps its status, holder, labels and reminders.

## When does a contact have the number?
- When its mobile, home or business phone, read by `pg_sms_number()` with the contact's own countries, is the number: 0171… and +49 171… are one. A fax number is none (`pg_contact_phone_is()`).
- A contact merged into another is followed to the one that stayed (`pg_contact_phone_held()`). A deleted contact has it no more, nor has a contact number that is another person's since the conversation was opened (`core/contact-number-since.md`).

## Which contact does the new conversation get?
- The only contact with the number as its mobile phone; with none or several, no contact (`ws_mail_phone_new_contact()`).
- A conversation opened because none was open keeps the contact its caller found: with several, SMS takes the oldest contact, WhatsApp the one of the profile name, else the newest.
- No screen ties a phone conversation to a contact by hand; only a merge changes its contact.

## What does somebody who answers see?
- The reply drawer, WhatsApp and SMS, says in one line that the contact no longer has the number and somebody else may read the answer (`number_left` of `ws_mail_phone_reply_form()`). The answer still goes.
- It is asked when the drawer opens, never by the list.

## What if two messages arrive at the same moment?
- They are taken one after the other by a database lock on the number (`ws_mail_phone_turn()`), so one conversation is opened. Four at once, 16 rounds: never two. (confirmed 1, 2026-12-31)

Pinned by `tests/workspace_mail_phone_holder_test.php`.

Related: docs/memory/workspace/mail-phone-conversations.md, docs/memory/core/contact-number-since.md
