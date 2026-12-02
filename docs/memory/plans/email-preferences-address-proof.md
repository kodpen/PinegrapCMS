---
name: email-preferences-address-proof
description: Plan, step EP1: a visitor not signed in changes the address on the e-mail preferences page through a confirmation link mailed to the new address (poll 30)
---

## What is decided?
- Owner (2026-12-02, `workflow/decisions-made-product-148.md`): the new address a visitor who is not signed in types on the e-mail preferences page takes effect only when the button behind a link mailed to that address is pressed.
- Today the branch of `email_preferences.php` for a visitor who is not signed in writes the new address to every contact of the old one at once, after refusing an address another contact has ("That email address is already in use…").

## Which rules hold? (architect, 2026-12-02)
- The save stores the other preferences (the lists, all e-mail) at once, as now. The address stays.
- After a save with a new address the page says one sentence, the same whether or not that address is a contact's and whether or not a mail went: a confirmation link was sent to the new address, and e-mails go to the old one until it is confirmed. The "already in use" error leaves this branch.
- The link is signed and stateless, as double opt-in's (`includes/fn/form_subscription.php`, `core/form-double-opt-in.md`): an HMAC under `ENCRYPTION_KEY` over a purpose of its own, the old address, the new address and the issue time; 7 days; nothing stored.
- Its page: GET shows both addresses and a button and never writes; POST checks `validate_token_field()` and the signature again; headers `no-store`, `noindex`, `no-referrer`.
- Confirming does what the save does today: every contact of the old address gets the new one, with today's `consent_log` rows (`previous_email`) and activity log. The page then gives the preferences link of the new address.
- A sentence for each state: confirmed; done already (no contact has the old address); run out; not valid; the new address is another contact's by now. In the last nothing changes, and the page gives that address's own preferences link, which only its holder reads.
- At most one confirmation mail a day to a new address and three a day from one old address; the page's sentence is the same when none goes. The wait is kept as double opt-in keeps its own (a `pending` row before each mail, `pg_fs_resend_allowed()`) or by the limits of `waf/form-submission-limits.md`.
- No schema. If the wait cannot be kept without a column or a table, the step stops and asks.
- The mail: plain text, queued, kept out of the failure log, as `pg_fs_send_confirmation()`. It names the site and both addresses and says to ignore it if the reader asked for nothing.
- Not touched: the signed-in branch, the one-click unsubscribe, the preferences link.

## EP1 (M): what does the step do?
- The link's pure functions (token, query, parse, state) in an `includes/fn/` module, with tests: a good link, a changed address, a run-out one, another purpose's token.
- The branch of `email_preferences.php`, for both faces: the legacy layout (`get_email_preferences.php`) and the `email_preferences` widget (`includes/fn/widgets_account.php`).
- The confirm page: a root file beside `confirm_subscription.php`, or that file with a second purpose; the worker's call.
- Every text through `lang()`, the Turkish with `tools/tr_add.php`.
- Sandbox with a mail catcher, 1440 and 375 px: the save, the mail, GET, POST and each state; a second save within the day sends nothing.
- Memory: a new `core/` file for the link and its page; the "left for a decision" line of `workflow/bug-hunt-areas-newsletter.md` corrected; `core/consent-log-writers.md` if a writer is added. The step's worker deletes this file.

Related: docs/memory/workflow/decisions-made-product-148.md, docs/memory/core/form-double-opt-in.md, docs/memory/core/consent-log-writers.md, docs/memory/waf/form-submission-limits.md, docs/memory/ui/form-mail-link-variables.md
