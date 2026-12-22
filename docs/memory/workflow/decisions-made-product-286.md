---
name: decisions-made-product-286
description: Decisions made, product part 286 (2026-12-22): a bulk campaign more than 24 hours late waits for a person; unpaid transfer cancels wait 24 hours after a long stop; event-bound messages
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-285.md`.

## Does a bulk campaign still go when its time passed long ago? (owner, 2026-12-22, agent channel poll, message 5354)
- Before: a scheduled e-mail or SMS campaign went the moment the general job ran again, however late: after a stop of days a "this weekend" offer reached people the week after.
- Owner (2026-12-22): "24 saati geçtiyse beklesin". A bulk e-mail or SMS campaign whose start time is more than 24 hours old is held: the bell tells the staff, a person sends it or cancels it. Not chosen: it goes however late.
- Architect's frame: a campaign sent in part is held the same way; the stop may be a failure or maintenance; a message sent to one person by a rule (an order's mail, a reminder) is not a bulk campaign and is not held.
- SMS (architect, 2026-12-22): an SMS campaign takes the state `paused` as e-mail has it (`sms_campaigns.status` is VARCHAR(16), no schema). It never falls back to draft: a draft does not say it waits. A paused one is changed, cancelled and deleted like a draft; only `ready` is sent; `GET /campaigns/sms` knows the value.
- Outside it: there is no bulk WhatsApp path, and an SMS campaign already in the queue needs no hold, since its unsent rows drop after 6 hours.

## Do unpaid transfer orders get cancelled right after a long stop? (owner, 2026-12-22, agent channel poll, message 5355)
- Before: when the general job had stood for days, its first run cancelled every bank transfer order past its payment time at once, also those whose payment had arrived meanwhile and was not yet matched.
- Owner (2026-12-22): "İptaller 24 saat sonra başlasın". After the general job stood more than 24 hours, the sweep that cancels unpaid transfer orders starts 24 hours after the first run; the staff are told once. Not chosen: cancel at once.
- Architect (2026-12-22): that notice is an operations alert code (`pg_ops_alert_codes()`, `pg_ops_alert()`), not a new kind of bell row.

## What happens to a message bound to an event that has started? (architect, 2026-12-22)
- A message whose time is set from the event's start and lies before it ("1 day before") is not sent once the event has started: it is closed and the Site Log says so. A message set after the event still goes.
- The rule looks at what the time is set from: a message timed from the booking itself ("1 hour after the booking") goes even when the event has started meanwhile.
- A message closed this way still builds the next message of its chain (the thanks after a reminder is not lost), but announces no `campaign.sent`: the event carries ids only, and a webhook or a flow would act on a send that never happened.

Related: docs/memory/workflow/decisions-made-product-285.md, docs/memory/commerce/booking-messages.md, docs/memory/platform/README.md
