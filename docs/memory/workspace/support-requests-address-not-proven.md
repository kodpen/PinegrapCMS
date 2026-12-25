---
name: support-requests-address-not-proven
description: My Account's support requests while the account's address is not proven: the row without its link, the subject shown, one sentence on where the answers go, pages opened into elements
module: support_requests, widgets_support_requests
---

## What does My Account show while the address is not proven?
- An account speaks for an address only once the address is proven, so it reads what came to that address only then.
- The requests the account sent itself (`source` `form` or `chat`) stay listed with subject, number, state and the last answer's date, without the link, also before any mail came in. An answered row adds "Answered by e-mail".
- One sentence as the list's first row: "The answers are sent to a***@example.com. They are shown here once this address is confirmed." (`pg_support_request_account_note()`, masked by `pg_comments_mask_email()`). When a listed request was made with another address (the account changed its own since), it names none.
- The sentence says nothing of how to confirm. Asked of the owner (agent channel poll 502): a "Confirm my address" button; it belongs beside this sentence and in a new account's welcome mail, both another job.
- Architect (2026-12-25): the rule holds now, before that button is there.
- `has_requests` stays true. No row is stored or changed: the proof is asked when the list is read, so proving the address brings every link at once, also of what came in meanwhile.
- Who keeps the links: accounts from before step 11.0.324 (1), a site without the column, an address proven by a provider, a membership's mailed link or a password saved from the Forgot password mail (`core/account-email-proven.md`). An ordinary sign-up starts not proven.

## Where is it done?
- `pg_support_request_account()` asks `pg_support_request_account_proven()` and hands it to `pg_support_request_account_view()`, whose `url` is then ''. The section and the list `account.requests` (`__request_url`) both read that view.
- A page opened into elements keeps its own link elements: `pg_support_request_account_unlink()` turns an `<a>` bound to `__request_url` into a `<div>`, drops any other element bound to it (a button), and puts the sentence first in the `pg-sw-requests` box and "Answered by e-mail" after the date of the last answer. A list in a box without that class gets no sentence.
- The designer's twin `_sdAccountRequestsHtml()` draws a row without an address the same way.

## Which subject does the row show?
- The conversation's, written once when it opens from what the account typed (else the form's name and reference code, or "Live chat #<id>"). Nothing rewrites it; a test reads every `UPDATE ws_mail_conversations`. A later feature that lets staff change it must keep the typed one for this row.

## Where else is the signed link printed?
- Only in the automatic answer, by mail to the conversation's address: unchanged. The bell and pushes go to the box's own people, "Make a request" in a chat answers the team with the number, the form's confirmation shows nothing of the request, the webhook carries ids only.
- A signed link stays valid once it is made (docs/memory/workspace/support-request-page.md).

## Tests?
- `tests/support_requests_address_not_proven_test.php`, `tests/account_closed_blocks_test.php`.

Related: docs/memory/workspace/support-request-page.md, docs/memory/core/account-speaks-for-proven-address.md, docs/memory/designer/account-tickets-requests-open-blocks.md
