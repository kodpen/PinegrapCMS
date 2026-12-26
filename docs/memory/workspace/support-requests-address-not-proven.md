---
name: support-requests-address-not-proven
description: My Account's support requests and the address each was made with: which open, the row without its link, the sentence on where the answers go, pages opened into elements, the line for staff
module: support_requests, widgets_support_requests
---

## Which support request does My Account open?
- My Account opens a support request whose address the account has proven.

## What does a row whose address is not proven show?
- The requests the account sent itself (`source` `form` or `chat`) stay listed with subject, number, state and the last answer's date, without the link. An answered row adds "Answered by e-mail". One of another source is listed only with a proven address.
- One sentence is the list's first row, about the rows without a link (`pg_support_request_account_note()`). All made with the account's own address: "The answers are sent to a***@example.com. They are shown here once this address is confirmed." (`pg_comments_mask_email()`). Another address among them: the answers go by e-mail to the address the request was made with; no address is named.
- Under it "Confirm my address" (docs/memory/core/confirm-my-address.md), only while confirming opens one of them.
- `has_requests` stays true. No row is stored or changed: the proof is asked when the list is read, so proving the address brings its links at once.
- A request kept under an earlier address the account had proven keeps its link: its line says `proven` (`workspace/support-request-follows-address.md`). One made with that address after the account left it does not.
- What counts as proven: `core/account-email-proven.md`. An ordinary sign-up starts not proven.

## Where is it done?
- `pg_support_request_account_addresses()` gives the address the account has proven, `pg_support_request_account_earlier()` the earlier ones by conversation; `pg_support_request_account_rows()` marks each row `proven` by its `customer_email`, and `pg_support_request_account_view()` leaves `url` '' for the others. The section and the list `account.requests` (`__request_url`) both read that view.
- A page opened into elements keeps its own link elements: `pg_support_request_account_unlink()` puts a `<div>` beside an `<a>` bound to `__request_url`, each with its condition on the address, hides any other element bound to it (a button) in a row without one, and puts the sentence first in the `pg-sw-requests` box and "Answered by e-mail" after the date of the last answer. A list in a box without that class gets no sentence.
- A condition goes into the element's first free `show_if` slot, or into a plain box around it when none is free or the slots are joined by "any".
- The designer's twin `_sdAccountRequestsHtml()` draws a row without an address the same way.

## What do staff see?
- Reply by e-mail says under the recipient that the request was sent from the site by an account that has not confirmed this address (`sender_note` of `ws_mail_answer_form()`).

## Which subject does the row show?
- The conversation's, written once when it opens from what the account typed (else the form's name and reference code, or "Live chat #<id>"). Nothing rewrites it; a test reads every `UPDATE ws_mail_conversations`. A later feature that lets staff change it must keep the typed one for this row.

## Where else is the signed link printed?
- Only in the automatic answer, by mail to the conversation's address: unchanged. The bell and pushes go to the box's own people, "Make a request" in a chat answers the team with the number, the form's confirmation shows nothing of the request, the webhook carries ids only.
- A signed link stays valid once it is made (docs/memory/workspace/support-request-page.md).

## Tests?
- `tests/support_requests_address_not_proven_test.php`, `tests/support_requests_test.php`, `tests/account_closed_blocks_test.php`.

Related: docs/memory/workspace/support-request-page.md, docs/memory/core/account-speaks-for-proven-address.md, docs/memory/designer/account-tickets-requests-open-blocks.md
