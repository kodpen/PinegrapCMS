---
name: account-speaks-for-proven-address
description: An account speaks for an e-mail address only once the address is proven: which doors ask pg_proven_email_address() before they treat an account as the owner of its address
module: privacy_request_form, support_requests
---

## When does an account count as the owner of its address?
- Architect (2026-12-25, PR #20335): an account speaks for an address only once the address is proven. `pg_proven_email_address($user_id, $email)` (`includes/authentication.php`) is the one question to ask; '' matches nothing. An account from before the upgrade (1) and a site without the column count as proven. What the column holds and who writes it: [[account-email-proven]]; how a member proves it from My Account: [[confirm-my-address]].

## What does a privacy request from My Account do?
- Proven: open at once, as before. Not proven: `unproven` with source `account` and the account's id, the 48-hour proof link and the 7-day sweep of a visitor's request; the page says before and after the send that a link goes to the account's address.
- Its proof link opens also while the public form is off (`pg_privacy_request_proof_served()`); any other link then answers 404.
- The link proves the request and never stamps the account: a first proof of a member's address has consequences of its own ([[account-email-proven-reset-link]]).
- The drawer says how the address is known (`pg_privacy_request_account_proof()`): proven by its link (the first audit line says `unproven`), the account's address is proven, was not proven, or the account no longer has this address.
- No other door files a request for a signed-in person: the API and the assistant only read requests (`api/api-privacy-routes.md`).

## What does a support mail do?
- `ws_mail_sender_records()` (`includes/workspace/mail.php`): the contact is found as for any sender; the account is tied only when its address is proven.
- My Account opens a support request whose address the account has proven. It lists those, and the ones the account sent itself, told by the conversation's `source`: `form` or `chat` (`pg_support_request_own_sources()`). Asked when the list is read; no row is changed.
- Architect (2026-12-25, PR #20429): the signed link of a conversation opens that one conversation for whoever holds it. The link was mailed to the conversation's address, so `pg_support_request_find()` asks neither the account's proof nor who is signed in; the list keeps its own rule.

## What else does My Account list, and by what?
- By the account or its contact, never by the address: orders and event tickets (`pg_order_rights_orders_sql()`), bookings, subscriptions, store credit, volunteering, referral and affiliate code, courses, ERP documents, chats.
- By the address, asking for the proof already: submitted forms ([[submitter-email-access]]; in My Account's own list those staff typed in for the address's contact, [[submission-for-the-customer]]), e-mail preferences, boxes and save ([[email-answers-own-contacts]]), linking a membership.

## Tests?
- `tests/account_speaks_for_proven_address_test.php`.

Related: [[account-email-proven]], [[privacy-request-form]], docs/memory/workspace/support-request-page.md
