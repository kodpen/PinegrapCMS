---
name: withdrawal-page
description: withdraw.php, the public page to withdraw from an order: its three doors, two steps and receipt, the receipt mail and its retries, the switch in Site Settings, what holds when it is off
module: withdrawal_page, withdrawal_online, withdrawal_receipt, guest_order_lookup
---

## How does a buyer withdraw from an order online?
- On `withdraw.php`, standalone as `track_shipment.php` is; it works without JavaScript. The model of [[order-withdrawals]] says what may be named and writes the statement; the page proves the order first (`pg_withdrawal_opened_by()`), by the three doors of the plan's rules. A mail's link is `pg_withdrawal_signed_url()`, a page's `pg_withdrawal_page_url()`; the order number and address go through `pg_guest_order_lookup()`, which the parcel page uses too ([[guest-shipment-lookup]]).

## How are the two steps kept to one statement?
- Step one is `pg_withdrawal_check()`, step two `pg_withdrawal_create()`. Step two's form carries a mark (`once`); the session keeps which statement it made, so a second press answers with the first receipt long after the model's 60 seconds, also when pieces are left.
- Then a redirect to `receipt=<id>`: a reload sends nothing. "The whole order" hides the boxes by CSS alone; what is typed in them then counts for nothing.

## Which words do the link and the button have?
- "Withdraw from contract here" (`pg_withdrawal_online_label()`) and "Confirm withdrawal": the words of Directive (EU) 2023/2673, art. 11a(1) and (3), in English, German, French and Spanish, read 2026-12-26 at the Publications Office (`publications.europa.eu/resource/celex/32023L2673`). Turkish is a translation. Never reword them; no setting changes them.

## How is the receipt sent?
- `pg_withdrawal_receipt_send()`: to the address of the statement and to `pg_order_mail_address()` when that is another one, in the statement's language, the time with the zone's mark and name ("CST" alone is several zones).
- `receipt_sent_at` is written when the mail to the address of the statement left (outcome handler `withdrawal_receipt` of the mail queue), not when it was queued.
- The queue tries a message several times, then gives it up on the bell. `pg_withdrawal_receipts_run()` (general job, before the mail pass) puts one into the queue once more when none is there or the only one was refused while no job ran, for three days: so the tries end.
- A site with no scheduled job sends at once; what is refused there stays under Communication › Sends with Retry.

## Where is it switched on?
- Site Settings › E-Commerce › Withdrawal online: `config_text` row `withdrawal_online`, no row is off. Refused while the legal period is 0, by the value the same save leaves. The card has the sentence for the shop's terms (`pg_withdrawal_online_terms()`).
- `pg_withdrawal_online_on()` is what every link asks. Off: 404 "This page is not available."; `pg_withdrawal_signed_url()` gives ''.

## Does the page answer while Commerce is off?
- Yes, while an order placed before can still be withdrawn from (architect, 2026-12-26); without one 404. Only the page opens, with no link into the shop; staff answer as ever ([[shop-off-what-is-owed]]).
- `pg_withdrawal_order_still_open()`: one query leaves out the orders delivered before the period began and those without the right, then `pg_withdrawal_order_state()` is asked of at most 100, the newest first. Kept in the `config_text` row `withdrawal_order_open`: a yes for the day, a no for an hour.
- An order whose delivery was never recorded stays open, so a shop that records none keeps the page.
- System Status has the tile "Withdrawal Online" while a shop in the EU that sells online has it off (`pg_withdrawal_online_wanted()`): a checkout page or an order of its own site; the till alone is none.
- No API route: none of the E-Commerce card's switches has one.

## What does the page cost?
- 26 queries for an order of 3 lines and of 40, 6 KB and 28 KB, no script (sandbox, 2026-12-26).

Tests: `tests/withdrawal_page_test.php`.

Related: docs/memory/plans/withdrawal-online.md, docs/memory/plans/withdrawal-online-rules.md
