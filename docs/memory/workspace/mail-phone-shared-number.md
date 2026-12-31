---
name: mail-phone-shared-number
description: The first WhatsApp or SMS message from a phone number that stands on several contact cards: opened without a contact, or with the one card the WhatsApp profile name fits
module: contact_phone_held
---

## Whose is the first message from a number on several contact cards?
- Architect (2026-12-31): an SMS opens its conversation without a contact. A WhatsApp message takes the card its profile name fits, when it fits exactly one of them; with none or several, no contact. Nothing else says who wrote.
- A number on one card alone gives that contact, whatever the profile name, as before.
- Before, SMS took the oldest card and WhatsApp the newest.

## Which cards count?
- Architect (2026-12-31): when a conversation is opened, the number's owner is read from the mobile field alone (however typed, with the card's own countries). A home or business phone does not make a number shared.
- Fits: `pg_contact_of_person_fit()` above 0, so two cards of one person with the same name are "several".

## Where is it decided?
- `pg_phone_number_contact()` (`includes/fn/contact_phone_held.php`), for SMS, WhatsApp and a conversation opened because the earlier contact lost the number. A new place that names the person of an incoming message asks it.
- WhatsApp's `pg_whatsapp_message_contact()` asks the same user's earlier messages only when the number stands on no card, or there is no number.

## Do the conversation and the kept WhatsApp row name the same contact?
- Yes, but for one case: `ws_mail_phone_ingest()` answers the conversation's contact (`contact_id`), and the `whatsapp_inbox` row and `whatsapp.received` take it, also when the message joins an open conversation.
- The one case (architect, 2026-12-31; `pg_phone_row_contact()`): in an open conversation, the message is by itself another card's, as when the profile name fits that card. The conversation keeps its contact and is not split; the row and the event name nobody: a row on the wrong card would go into that person's data export and be erased with them.
- Without a conversation the row, the bell's link and the event have the function's own answer.

## What happens in a conversation without a contact?
- `whatsapp.received` has `contact_id` 0 and no person's flow record; no customer's channel gets a line. The names shown are the sender's profile name or the number, never a card's.
- No screen ties it to a contact, so it does not say that the number stands on several cards.

## What is the known limit?
- An open conversation belongs to the number. A person who writes later from a shared number lands in the conversation that is open. While both cards keep the number, the conversation stays the first one's; only the kept row and the event leave the contact out, and only when the profile name tells the two apart.

Tests: `tests/workspace_mail_phone_shared_number_test.php`, `tests/whatsapp_shared_number_test.php`.

Related: docs/memory/workspace/mail-phone-number-holder.md, docs/memory/platform/whatsapp-webhook-events.md, docs/memory/core/shared-phone-number-tick.md
