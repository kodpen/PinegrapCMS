---
name: hours-stored-rates
description: Stored hourly rates of tracked time (ws_time_rates, time_rates.php): person, customer, channel; which one fills an invoice draft, where each is typed, who reads one, what it goes with
---

## Which rate fills a line?
- Architect (2026-12-26): the first that exists, in the bill's currency alone, never converted: the person's on the channel; everyone's on the channel; the person's for the customer; everyone's for the customer; the person's own. None: the box is empty.
- `ws_time_rate_pick()` (pure) is the one place that reckons it, `ws_time_rates_for()` reads for several people. Whatever bills an hour asks that one.
- 0 is a rate (work not charged), an empty box is none: `ws_time_rate_typed()` answers null for empty. At the issue an invoice line at 0 is still asked about (`erp_zero_price_refusal()`).

## How does the draft form use it?
- "Hourly rate" opens with the rate for everyone, a person's box only with a rate of their own; one person alone has theirs in the one box (`ws_task_time_rate_boxes()`). A line under the box says where the figure came from and goes as soon as it is typed over.
- Changing the days fills again only the boxes nobody typed in. Somebody whose hours were written after the form was opened is billed at the rate stored for them (`ws_task_time_rates_unshown()`).
- A rate changed later touches no draft: the draft holds the figure.

## Where is each typed?
- A person's own: the "Hourly rate" card of Edit User (for the team, and for somebody who left it while a rate is kept), and the pencil on their card in a channel. A customer's: "Hourly rates" on Edit Account (not for a supplier). A channel's: "Hourly rates" on its "Time spent" card.
- Each writes only the boxes changed since it was drawn (`was`). The Site Log line names the record and no figure.

## Who reads and writes one?
- Architect (2026-12-26): ERP write access, and Manager and above (`ws_time_rates_may()`); not the read-only accountant, a colleague or another member of the channel.
- A person reads their own on their card in a channel, once there is one. What a customer or a channel pays for them is not shown there.
- No API route or MCP tool gives one: `ws_person_card()` is the API's too, so the rate is added in `ws_person_card_action()`. The boxes carry `data-pg-secret`, so the assistant's look at the screen leaves them out.

## When does a row go?
- With the account and at an erasure: `pg_user_doors_close_queries()`; the dry run counts it under "Hourly rates" and the export lists it. With a discussion deleted for good: `ws_time_rates_forget()`. Current accounts and channels have no other delete; one that is added calls it.

## What of another base currency?
- After the base currency moves, the rows in the old one stay and fill nothing. The boxes are the new currency's, empty; under them each of the three cards says "Kept in another currency, not used: 850.00 TRY" with "Delete these rates" (`ws_time_rates_other()`), so nobody looks for a rate that seems lost. A person's card in a channel shows the base currency's alone.

Tests: `tests/workspace_time_rates_test.php`, `tests/workspace_rate_per_person_test.php`.

Related: docs/memory/workspace/hours-draft-rate-per-person.md
