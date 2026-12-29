---
name: trade-walks-left-untried-hunt
description: Hunt (2026-12-29, #23165) of the lines the trade walks of 28 December left not walked, not tried or only read: which was tried, whose it was, how it came out; three faults fixed
---

## Which lines did the trade walks of 28 December leave, and how did each come out?
Walked on a sandbox through the screens and the public pages; mails read from a local catcher.

| Line | Hunt | Result |
|---|---|---|
| Transfer under an unknown name; receipt on the wrong account | #22982 | clean |
| Deposit left with a supplier; deposit in EUR | #22973 | clean; the printed statement's head: fixed |
| Part of a deposit kept against a late fee's invoice | #22951 | clean |
| Gift card, membership and goods in one order, refund and cancel | #22951 | clean |
| Counter sale to a member | #22951 | days right; two contacts read the same: fixed |
| Personal data export by its button; Answer tab of an erasure | #22951, #23035, #23040 | clean |
| Credit limit at the door, broken bottle, offices' month | #23099 | clean; a till sale kept "Partially paid": #23104 |
| Custom `my_account.php` template opened | #23099 | clean |
| Several recipients across a quantity step; dealer price beside steps | #22976 | clean |
| Four buyers in one second of the last piece | #23089 | clean |
| Delivery note list with an order older than 90 days | #23061 | fault, fixed by #23113 |
| Site restored where sessions live in Redis | #23086 | clean; lost `config.php` settings fixed by #23086 |
| The general job run whole, unpaid dated tickets | #23043 | clean |
| Question before disabling an agent, notice after | #22986 | clean |
| `updated_since` around a date taken off and put back | #22983 | clean |
| A guest and a note; tasks that go to another channel | #22985 | the guest reads the note's title only; card: fixed |

## What was fixed?
- The printed statement counted a "Deposits held" total row as a movement and could print an empty first day (`erp_statement_print_period()`).
- The Customer box of a counter sale showed a member and the contact of an order they once gave without signing in as two equal rows. Rows that read the same now end with "Member ID: …", or `#` and the contact's number (`pg_local_order_customer_rows_told()`).
- A guest's page names a task only while it is in the guest's channel, else "This task is no longer in this channel." (`ws_guest_task_card()`).

## What does the general job do with unpaid transfer orders?
- The first run after the job stood still for over a day cancels nothing, nor does it touch an order placed before the setting's limit. After that each unpaid one is cancelled and mailed once and its places come back; an order whose guest was checked in stays. `job.php` opened in a browser asks for a signed-in manager.

## What was struck out?
- Dues paid by card on the site: My Invoices takes no card payment, a feature. The yearly meeting: `designer/general-assembly-hunt.md`. A campaign of 3,000: #23086. A guest reading a note's text: a feature.
- A repeating invoice when the house is sold: it goes on until a person stops it, by design (`erp/solar-firm-hunt.md`).

## What is still untried?
- A set for two with goods beside a class (#22969), a flow with a delete step (#23058), a text message campaign (#22981, needs a provider), "Quantity prices" drawn on a designer page.
- Whatever needs a real payment service, carrier, bank or mailbox.

Tests: `erp_statement_print_test.php`, `counter_sale_contact_rule_test.php`, `workspace_guest_rooms_test.php`. Related: docs/memory/commerce/shop-walks-left-untried-hunt.md, docs/memory/workflow/bug-hunt.md
