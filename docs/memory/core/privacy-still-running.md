---
name: privacy-still-running
description: What a retention rule leaves alone because it still runs: the skip reasons of an order, a person, a form and a conversation, when each ends, where a new kind is added
module: privacy_still_running
---

## Where is it asked?
- `includes/fn/privacy_still_running.php`, called by `pg_privacy_rule_one()`, loaded there only. Each function answers skip reasons with counts; the next pass asks again and takes the record once the reason has ended. A new kind of thing with an end of its own is added here, its words in `pg_privacy_rules_labels()` and in the help line of the Retention rules card.

## What holds an order (rule `orders` by itself, `privacy-rule-order-alone.md`; a passive contact by all their orders)?
- `event`: a line of an event not over yet, with a ticket or without; a series until its last date. Not a void ticket or a line given back.
- `to_send`: goods to send or hand over (`pg_privacy_coming_orders()`); a pre-order until its product is out and 90 days after, however old the order; access not opened yet; a proof touched in the last 90 days.
- `return_period`: the shop's or the order's own return days still run.
- `subscription`: also a PayPal recurring profile that is on (`privacy-running-subscription.md`).

## What holds a passive contact?
- `access`: a member ID whose membership has not ended (no end date is for life; the card says how many stay for it), or a folder access not ended. `points`: reward points while the program is on. Neither for a disabled account's access or points.
- `consent`: a marketing consent in force (`privacy-rule-newsletter-member.md`). `shown`: a record of theirs the site lists. A course certificate holds nobody (`privacy-rule-course-certificate.md`).
- `commission`: pending or payable, or a recurring profile that still makes some.
- `waiting`: a cart quote before its last day, an approval asked of them, a place on an event's waiting list, an application to judge.
- `active` also reads: the team's last mail, their Workspace room, plans about them, a cart quote made, a wait for a product.
- `balance`: only a card that can still be spent.

## What holds a submitted form?
- `shown`: the site lists the record, whoever wrote it, or the team wrote it and the form is on the site (`privacy-rule-listed-record.md`).
- `judged`: no decision, and its programme is open or something happened to it in the period.
- `active`: an answer or a change in the form's own period. Not for a topic that stays with other people's answers: its sender goes in time (`erased-member-topic-stays.md`).

## And a customer conversation?
- One with a reminder or a plan dated in the period or ahead is no candidate (`pg_privacy_mail_conversations_where()`).
- Architect (2027-01-01): one still open is no exception, its term counts from the last message.

## Who runs when several rules are due?
- `pg_privacy_rules_turns()`: those that begin a pass first, those under way last; each has an even part of the time left (`pg_privacy_rule_turn_end()`), and does one record at least.

Tests: `tests/privacy_still_running_test.php`, `tests/privacy_retention_test.php`, `tests/privacy_mail_conversations_test.php`.

Related: docs/memory/core/privacy-retention-rules.md, docs/memory/core/retention-running-things-hunt.md
