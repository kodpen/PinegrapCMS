---
name: walk-in-queue-notices
description: A walk-in queue number's notices (WQ3): taken and ahead once, one called message for each call; the bits, the reference, WhatsApp, then SMS, then e-mail; kind queue as a service message; the texts
module: walk_in_queue_tickets
---

## Which notices go?
- `pg_waiting_notify()`: taken (with the link), ahead (when no more than the place's "Tell when N are ahead"; with the link), called (the desk's name; sent by Call next).
- Its bit (1, 2, 4 in `notices`) is claimed by one conditional UPDATE first (`pg_waiting_notice_due()` is the same test), so two Call next clicks on one call send one. A number taken with N or fewer ahead gets the ahead bit at once, no second message; not a booking taken before its time, which stands at the booked time (`pg_waiting_take_notices()`, #13705).
- `pg_waiting_notify_ahead($place, $service)` runs after a number leaves and on Call next.

## Does a number called again get a second called message?
- Yes, one called message for each call (owner, 2026-12-05, #13709). Not here moving the number back (`pg_waiting_not_here()`) and Send to another service (`pg_waiting_transfer()`) clear the called bit in the UPDATE that puts it back to waiting (`pg_waiting_notices_wait_again_sql()`, keeps `PG_WAITING_NOTICE_KEEP_ON_WAIT_AGAIN` = 251). The next Call next sends it with that desk's name; after a transfer with the new number.
- The ahead bit stays: "N are ahead" is not sent twice. Call again sends nothing: it is the same call.
- Symptom fixed: a person not there at the first call was called again silently, then left as Not here.
- A phone: WhatsApp when the place's WhatsApp is on and the event `queue_taken` / `queue_ahead` / `queue_called` is set on the WhatsApp Messages card, else SMS (`pg_sms_enqueue()`, kind `queue`, reference `pg_waiting_notice_reference()`: `queue:<id>:taken`, `queue:<id>:ahead`, `queue:<id>:called:<called_at>`, 2 hours to expire).
- The SMS outbox and the WhatsApp queue drop a reference they have seen, so each call has its own. Texts: the place's own or the standard one; `{number}`, `{desk}`, `{link}`, `{place}`, `{ahead}` filled.
- Service messages (owner, poll 207): kind `queue` is not commercial in `pg_sms_kinds()`, no marketing consent is asked; the queue events refuse a MARKETING template (`service` in `pg_whatsapp_message_events()`, a log line, then SMS) and expire in 2 hours.

## What if the phone cannot get the message?
- The phone comes first, but a message refused before it is handed over, for any reason (no provider, a number refused), falls to the next road in the same `pg_waiting_notify()` call: WhatsApp, then SMS, then the e-mail address when one was given and the place's e-mail notice is on.
- The bit is claimed once for the whole call, so it still stands for one message. One handed to the provider that fails later sends no second message. The same for a number staff add at the desk.
- Symptom fixed (#20983): on a site with no SMS provider a person who gave a phone number got no notice at all, though an e-mail address was typed beside it.

## How was it checked?
- `tests/walk_in_queue_tickets_test.php` (texts, channels, bits, the kind and the WhatsApp events); `tests/walk_in_queue_desk_test.php` (a second called message after a move back or a transfer, none on Call again, one for two clicks). No database, SMS provider or Meta account in the cloud session: no notice was sent.

Related: docs/memory/commerce/walk-in-queue-number-page.md, docs/memory/platform/whatsapp-order-messages.md, docs/memory/platform/sms-outbox-queue.md
