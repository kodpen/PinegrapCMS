---
name: support-request-follows-address
description: When an account's new address is proven, its support requests follow it from an address that had been proven too: which ones, when, the line kept, the reply box notice
module: account_address_changed, support_requests, support_request_address
---

## What happens to an account's support requests when its address changes?
- When an account's new address is proven, its support requests follow it from an address that had been proven too (#20843).
- Those tied by `user_id` whose `customer_email` was that old address take the new one: open and waiting ones at once, a closed one when it opens again. One begun from another mailbox keeps that mailbox; one tied only to a contact stays.
- Until the proof, and always when the old address had never been proven, the conversation stays and the answer goes where it says. The reply box (Workspace and E-mails) shows one line, the key `notice` of the answer form: "The account has another e-mail address now. …".
- A closed one is answered at, and joined by mails from, the new address already: `pg_support_request_address_now()` is the address to ask for wherever `customer_email` decides about an answer or a thread.

## How is the old address known when the new one is proven?
- No column. `pg_account_address_changed()` writes a line for each such conversation right after the change (`pg_support_request_address_lines()`): a `ws_messages` row of kind `system`, `sender_id` the account, `file_id` 0, `file_name` = `T<conversation id> proven <old address>`, without `proven` when it had not been.
- The words say "The account of request #T<id> has another e-mail address now. It was … before.", in the staff language; the row's time says when. The E-mails pane draws it between the mails, the channel under the card.
- Only lines of the account the conversation is tied to now count (`pg_support_request_address_history()`).

## Who moves them?
- `pg_support_requests_follow_account($user_id)`, called by `pg_user_email_verified_stamp()` (every proof, `core/account-email-proven.md`) and at the end of `pg_account_address_changed()`. It asks for the proof itself, so both orders are right: the change first or the proof first.
- `pg_support_request_address_follow($conversation_id)` after every write that opens a closed one: the intake, the status control, an answer sent, the Sent folder, a form's answer. A new door that opens one calls it too.

## Which mails does the request's page show after a move?
- Those from or to `customer_email` or an address the conversation's lines name as proven (`pg_support_request_addresses()`), nothing else: mails of other people and answers only to them stay with the team.
- `pg_support_request_item_visible()` and `pg_support_request_items_where()` take that list; the API and the Workspace go through the same function.

## Who else reads the earlier addresses?
- `pg_support_request_account_earlier($user_id)`, one read for all of an account's conversations: My Account's list, and the record that passes to another account. An account with 200 requests in a channel of 20,000 lines: 24 ms, the whole list 33 ms (confirmed 1, 2026-12-25).

## How fast? (measured on MariaDB, 2026-12-25)
- 20,200 conversations: a request's addresses 2 queries, 0.3 ms; in a channel with 20,000 system lines 9 ms. An account with 200 requests: the change 40 ms, the proof 1.8 s, once (confirmed 1, 2026-12-25).

## What is left as it is?
- A mail in Send later keeps the address it was written to; a survey goes to the conversation's address.

## Tests?
- `tests/support_request_address_test.php`, `tests/account_address_changed_test.php`.
