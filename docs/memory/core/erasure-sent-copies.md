---
name: erasure-sent-copies
description: A personal data erasure takes the person's phone out of key codes' notes, their address off sent reconciliation letters, and the mails about them sent to others; what stays [decision]
module: privacy_sent_copies
---

## What happens to a key code's note?
- Architect (2026-12-25): the number is taken out of every key code note that holds exactly that person's number; the rest of the note, the code and its use stay. It is the number that goes, never the staff's words, so a note rewritten by hand is treated the same. New notes keep being written with the number (`includes/fn/whatsapp_offer.php`).
- Exactly that number: its E.164 digits as the erasure matches them elsewhere, with or without the plus, never a part of a longer row of digits.
- Where the erasure asks about a number several people have, it goes only with that tick (`shared-phone-number-tick.md`).
- The code can still be used by whoever holds it. The result screen counts the notes ("Notes of key codes") and shows no number.
- The notes are read in batches by id; only those that hold the digits leave the database.

## What happens to a reconciliation letter's address?
- Architect (2026-12-25): `erp_reconciliation_log.sent_to` is an address the system copied: it becomes the person token, on the letters of the person's accounts and on any other sent to their address. Every reader shows it through `pg_privacy_shown_address()`.
- The kept letter stays and is listed, as the invoice PDFs are.

## What happens to an outside approver's note?
- Architect (2026-12-25): `ws_approval_guests.note` is emptied as `prototype_verdicts.note` is; the decision and its day stay.

## What happens to a mail about the person that went to somebody else?
- The notice of a form's submission or an order, sent to the staff, holds the person's name, address, phone and answers. The erasure deletes it from the Sends list with the person's own mails: found by the record it names (`pg_mail_about_ids()`, `mail_queue.php`, scope list `mail_ids`), counted under "E-mail messages". Before (#22890) it stayed 7 days sent, 30 days failed, and could be sent again.
- An order's mail not sent yet is left to go: it can be somebody else's ticket or key. What arrived in a mailbox is out of reach.

Related: docs/memory/core/erasure-order-texts.md, docs/memory/core/privacy-copied-texts.md, docs/memory/core/erased-person-shown.md
