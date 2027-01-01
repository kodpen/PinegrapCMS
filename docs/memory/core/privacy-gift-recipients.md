---
name: privacy-gift-recipients
description: Personal data erasure and export: other people's orders whose recipient has the person's name with their phone number or full address; how they are matched, ticked and what an erasure replaces on them
module: privacy_gift_recipients
---

## What do the two screens name? (architect, 2026-12-25, #20736)
- Personal data erasure and Personal data export name, as a count with a link to each order, other people's orders whose recipient has the person's name together with their phone number or their full address. Never the name alone. The card is "Other people's orders sent to this person".
- The export's file stays as it is; its screen says the count and that these orders are not in the file.
- Places of other people's orders that carry the e-mail address have a card and ticks of their own, and a ticked place is in the file: `privacy-order-places.md`.

## When is a recipient a match?
- The name: one of the person's names (`pg_privacy_person_names()`) and nothing more, in any case, with or without Turkish letters.
- The phone number: the same `pg_contact_phone_key()`, so 0532, +90 532 and 532 are one.
- The full address: the same street lines and town, and no other part (district, state, postcode, country) that both hold and that differs.
- Numbers and addresses come from the contacts, the bills of the person's orders, and recipients and address book entries of their own that carry the name.

## What does an erasure replace on them?
- Staff tick which are this person; nothing is ticked by itself. An id that is no match stops the whole erasure before anything is written (`gifts.refused`).
- A ticked recipient gets the replacement a recipient of the person's own orders gets, by the same field lists: the address, the shipping label with its file, the recipient of the delivery note, the answers of the shipping form. The buyer's data stays, on the note too.
- Kept and named: contracts accepted with these orders, delivery notes with a kept PDF or a note.
- Ticks also stand on the Answer tab of an erasure request, as an open request holds the erasure screen.
- The audit line keeps `gift_recipients_replaced` and `gift_recipients` (what stays): counts and order ids.
- An erasure finished later keeps the ticks of its first run with its state (`pg_privacy_gift_kept()`): a ticked recipient is replaced and counted once, and every line names all that stay.

## When may one be replaced?
- `pg_privacy_gift_state()` says where the goods are and `pg_privacy_gift_clears()`, alone, whether that is enough. The address counts, not the whole order.
- Yes: the order is cancelled, or View Order calls that address Delivered.
- Architect (2026-12-25): yes also for goods sent with no tracking number. Their row says "Shipped on <day>, arrival not recorded"; whoever ticks it decides, and no number of days is asked for.
- No: something is still to be sent, or a tracked parcel is on its way or coming back. The recipient stays and the row says so.
- No: a running subscription began with that order and no other address is chosen for it (`renews`, `subscription_first_orders.php`): each renewal copies this recipient. Before (#24197) a ticked one was replaced, and the next charge was taken for an order with no address. Cancel the subscription or choose another address first.
- A tracked parcel the carrier never closes: a Delivery Date typed on View Order marks it delivered, and the row can be ticked then; it says where, and that the buyer gets the delivery e-mail where an "Order Delivered" profile is on or a live flow mails at every delivery (`pg_privacy_gift_buyer_mail()`; when that e-mail goes is not changed). Tried on a sandbox (confirmed 1, 2026-12-25).

## What does the read cost?
- No index of `ship_tos` serves a name, so the table is read once from end to end, only when a person was chosen. 1,000,000 recipients on a sandbox (MariaDB, 2026-12-25): the read 0.7 to 1.2 s, each screen about 1.1 s with a common name (2,309 namesakes). An index on the names is not used by this search.

Test: `tests/privacy_gift_recipients_test.php`.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-copied-texts.md, docs/memory/core/privacy-request-holds-erasure.md
