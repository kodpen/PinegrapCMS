---
name: erasure-sent-copies
description: A personal data erasure takes the person's phone number out of the notes of key codes, and their address off the reconciliation letters sent; what stays [decision]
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

Related: docs/memory/core/erasure-order-texts.md, docs/memory/core/privacy-copied-texts.md, docs/memory/core/erased-person-shown.md
