---
name: decisions-made-product-301
description: Decisions made, product part 301 (2026-12-23, owner): an account binds a membership itself, Manage Reservations Separately locked while sold, a moved or cancelled event tells who reserved
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-300.md`.

## How does a membership bought as a guest reach an account the buyer already has? (owner, 2026-12-23, agent channel poll 383, message 5816)
- Before: the membership stayed on the order's contact, the members' page stayed closed to the account, and the membership entrance refused the address as in use; only staff could join the two.
- Owner (2026-12-23): "Doğrulanmış hesap kendisi bağlasın". The other choice was that staff joins them, as before.
- A signed-in account whose e-mail is verified types the member number at the membership entrance. It binds only when the contact holding that number has the account's e-mail (trimmed, case ignored, no folding of a +tag).
- It writes the member number and the later end date (no end wins) to the account's contact; the membership group follows. No contacts are merged and `orders.contact_id` stays. An account without a contact takes the matched one.
- Architect (2026-12-23, #18909): the receipt page and its plain text write the member number only to a reader signed in to the order's account, or when this order opened the account; else the line says only that the membership is open in the account. The order e-mail keeps the number.
- An account that already holds another member number, another or an unverified e-mail: staff, as before.
- Every refusal says one same sentence. Ten failed tries in 24 hours per account, then 429 with Retry-After (`waf_rate`). One audit line. No schema.
- Unchanged: membership days open no account (`commerce/order-access-account.md`); which account an order joins (`decisions-made-product-232.md`, `decisions-made-product-283.md`).

## Can "Manage Reservations Separately" change once places of the event are sold? (owner, 2026-12-23, agent channel poll 382, message 5790)
- Owner (2026-12-23): "Satış varken değişmesin". Changing it moved the count of places between the event and its dates under orders that hold them (issue #18560).
- While an order that is not cancelled holds a place of the event the switch cannot change; it opens again when every such order is cancelled or returned.
- One pure function for every write: Edit Event (also where another box changes the switch on its way), the API and the Workspace's change card. The box is shown disabled with one sentence.
- Events switched before this are not repaired. No schema.

## Are the people who reserved told when an event's date moves or is cancelled? (owner, 2026-12-23, agent channel poll 380, message 5735)
- Owner (2026-12-23): "Anahtarla, kapalı başlasın" — a switch that starts off. Before, nobody was told.
- The switch "Notify the people who reserved" is on Edit Event's save that moves a date, on the Delete question and on Remove of one date, shown only while `pg_calendar_event_places_reserved()` counts places on dates to come. The API takes a boolean, default false.
- Architect (2026-12-26): the Workspace's change card carries the same switch for a deletion and for a move of date or place, off at the start and set only by the person who applies it (`workspace/workspace-change-choices.md`).
- One e-mail an address an action, only when the start, end, all-day mark or location changed, or the date no longer takes place. It gives the old and the new time and place, or that the date is cancelled, and promises no refund.
- Transactional, queued as the stock notice is, one log line. No schema.

Related: docs/memory/commerce/order-access-contact.md, docs/memory/commerce/event-changed-after-sale-hunt.md
