---
name: site-problem-report-feedback
description: Step SR6 of the site problem report plan: the account menu's Feedback row opens a Send feedback window; what the site sends, how it reads each answer, how the window is put together
---

## What is built, and what is not?
- The Feedback row of the panel's help menu (`#feedback_link`, `includes/fn/output.php`) stops opening a Microsoft form: it opens a "Send feedback" window in the panel, and both `forms.office.com` addresses leave the code. Owner (2026-12-13, `workflow/decisions-made-product-224.md`).
- No "Report this error" on a Site Log line: errors go by themselves with the daily report of a site that said yes.
- Shown where the row shows today (never under a private label); not in demo mode.

## How is the window put together?
- A form window copied from the Design examples screen, titled "Send feedback". One text field, required, at most 2,000 characters, with its count. "E-mail for an answer", optional, empty. A check "Include this site's address", unticked.
- Under them one quiet line: sent with it are the screen you are on, the software version and the panel's language; it is kept for 90 days and no IP address is stored.
- Buttons: Send feedback (the one accent button), Cancel. Sent: the window closes on a thank-you notice. Not sent: the window stays with what was written and says why.

## What does the site call?
- `POST` to `pg_vendor_api_url('/feedback')`, no key, one JSON object of at most 16 KB: `format` 1, `text`, and when known `screen` (the panel file's name the window was opened on, `[a-z0-9_]+\.php`, at most 64, no query string), `version`, `language`, `reply_email` (a valid address of at most 190).
- Headers: `X-Pinegrap-Install` always, the report's own id from `data/problem_report.json` (`platform/problem-report-send.md`); a site with none makes one, the report still off. `User-Agent` `Pinegrap/<version>`. `X-Pinegrap-Site` only when the check is ticked. Never `X-Pinegrap-Env`, `Authorization` or a cookie.
- Sent by a panel action (session, the screen's token) in the person's own request; the text is kept nowhere on the site.

## What does each answer do?
- 202: sent, the thank-you.
- 400, 403, 413, 422: refused; the window says it could not be accepted and keeps the text.
- 429: the wait of `Retry-After` is kept in the state file; Send is refused until it passes, and the window says when.
- 500, 503, any other status, no answer: the window says it could not be sent now; the person sends again. Nothing is retried by itself.

## What does the step hold?
- One step, `[plan:site-problem-report] SR6 — Send feedback`, a screen step. Pure functions for the body, the headers by the check and the reading of each answer, under test red first with a stand-in; the anonymous send is shown to carry no site, as the report's test does.
- The transfer's row for the Privacy centre (`core/privacy-inventory.md`): what the person writes and the optional address, sent only when they press Send.
- One feedback end to end after the owner says the feedback intake answers. Only what the site sends and reads is written in this repository (`workflow/decisions-made-product-220.md`).
