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
- A message refused before it is handed over, for any reason, falls to the next road in the same `pg_waiting_notify()` call (`pg_waiting_notice_roads()`): WhatsApp, SMS, then the e-mail address when one was given and the place's e-mail notice is on. The same for a number staff add.
- The bit is claimed once for the call: one message. One handed over that fails later sends no second.
- `pg_sms_enqueue()` queues a number the provider does not text, so `pg_sms_reachable()` is asked first.
- Symptom fixed (#20983): with no SMS provider a person who gave a phone got no notice, though an e-mail address stood beside it.

## What do the screens promise?
- The number page and the kiosk ask for a phone or an e-mail address, whichever the site can use, or print no line (`pg_waiting_notice_promise()`). Set-up says beside SMS and WhatsApp why they cannot send, with a link to the settings, and leaves them out of the row's line (`pg_sms_site_refusal()`, `pg_waiting_whatsapp_refusal()`).
- `pg_waiting_whatsapp_refusal()` names the queue's events and its sentence and asks `pg_whatsapp_messages_refusal()`; the events' `service` mark refuses a MARKETING template there too.

## How was it checked?
- `tests/walk_in_queue_notice_roads_test.php` (each road, the claim), `walk_in_queue_tickets_test.php`, `walk_in_queue_desk_test.php`. On a sandbox with no provider a number with phone and e-mail queued one mail. No SMS provider or Meta account was tried.

Related: docs/memory/commerce/walk-in-queue-number-page.md, docs/memory/platform/whatsapp-order-messages.md, docs/memory/platform/sms-outbox-queue.md
