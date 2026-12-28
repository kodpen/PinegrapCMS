---
name: record-leaves-its-account-whole
description: "This account no longer sees the record": what goes with the record (contact, followers, support request, unpaid fee order, IP address), what stays, the order of the steps, a part that fails
module: record_sender_leave
---

## What goes when an account no longer sees a record?
- Architect (2026-12-25): When staff say that an account no longer sees a record, the record leaves that account whole: its request, its unpaid order and the sender's address go with it.

| Part | What happens |
|---|---|
| Contact | the account's own is replaced by the new account's, else none; another person's stays |
| Followers | the account's rows go, the new account follows as a sender does |
| Support request | stays when made with an address the first account has proven, goes along with the new account's, else (or both) to no account; answers still go to the address it was sent from |
| Fee order nobody paid | ended (`pg_form_fee_delete_one()` with `of_form`), and the record lets go of it |
| Fee order paid or being paid | stays the first account's and the record's, and the screen says so; an order's customer is never changed. So does one of somebody else: a record staff typed in for a caller |
| `forms.ip_address` | 0; the log line says that it was removed, not what it was |

## Who does it, and in which order?
- `pg_record_sender_leave()` (`includes/fn/record_sender_leave.php`), called by Edit Submitted Form, the API's `remove_sender` and the assistant's change.
- The order's locks, then one transaction: request, followers, sender with contact, the new follower, IP address, the fee order last, because a payment service cannot be asked back.
- The record names the order while the service is asked: money it did take marks the record paid and the order stays.
- The new account follows before the address is emptied: `pg_comment_author_sql()` reads it for an account without a contact.

## What when a part fails?
- Rollback, and `pg_record_sender_put_back()` for a table still on MyISAM. The record stays as it was, and the answer names the part (`sender_failed` in the API).
- The service has cancelled and a later write fails: record and order stay with the first account, unpaid. Paying again asks the service about the earlier payment first and starts a new one.

## How does the new account pay?
- With an order of its own when it finishes the record. A draft never finished asks the fee as always.
- A record sent before gave its form's part already, so a second finish asks nothing. The audit line `fee_order_ended` says that the fee is still owed (`pg_form_finish_fee_open()`): set to incomplete, its finish asks the fee alone. Staff who finish it write the unpaid offline order.
- A complete record asks for no fee until then, and the line before the save says so.

## Where is it said before the save?
- `pg_record_sender_lines()`, a line only for a part it touches: under the tick, as rows of the change card, in `detail.sender` of the API's dry run. The request's link needs the right to its channel, the order's number the order right. A decision in a channel names no order.

## What does an emptied IP address mean to its readers?
- Nothing with a contact or no account; for an account without a contact it is the state of a submission sent over IPv6 (`submission-sent-over-ipv6.md`), and on a sandbox a member's record was in the export and the erasure while one of staff was named to a person in both lists.

## What does not move?
- E-mails already sent, audit lines, and a file the first account uploaded to the record: it is part of the record. A signature keeps its own evidence (`form_signatures`).
- The confirmation page of a form just sent: it belongs to the visit that sent the form, not to the account, and ends with that session.

Tests: `tests/record_sender_test.php`, `tests/form_finish_test.php`.

Related: docs/memory/core/record-address-change-sender.md, docs/memory/designer/custom-form-fee-record-deleted.md, docs/memory/designer/custom-form-finished-later.md, docs/memory/workspace/support-request-page.md
