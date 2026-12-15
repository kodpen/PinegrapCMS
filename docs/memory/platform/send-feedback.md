---
name: send-feedback
description: Send feedback (SR6, #15363): the Feedback row opens a panel drawer; the /feedback body, headers by the check, each answer, its own installation id
module: vendor_feedback
---

## What does the Feedback row do?
- Help & Support › Feedback (`#feedback_link`, `pg_account_menu()` in `includes/fn/output.php`) opens the "Send feedback" drawer (`#pg_feedback`, `pg_vendor_feedback_dialog()`, printed beside the shortcuts dialog by `output_header()`). The two Microsoft forms (`forms.office.com`) are gone (#15363). Owner (2026-12-13): decisions made, product part 224.
- Not drawn under a private label (that branch draws its own links) nor in demo mode (`pg_vendor_feedback_shown()`); hosted sites keep it.

## How is the window put together?
- Copied from the Design examples drawer (`pg_look_examples_drawer_section()`): "Your feedback" text area, required, `maxlength` 2,000 with a live count; "E-mail for an answer", optional; switch "Include this site's address", off by default; one meta line saying the screen, the software version and the panel's language go with it, kept 90 days, no IP address.
- Foot: Cancel, then Send feedback (the filled button). Sent: the drawer closes, form reset, a success toast thanks the person. Not sent: the drawer stays, the text is kept, a red line says why.

## What does the site send?
- Panel action `feedback_send` (`includes/panel/system.php`, `any_role`, token): `POST pg_vendor_api_url('/feedback')`, body by `pg_vendor_feedback_body()`: `format` 1, `text` (trimmed, at most 2,000 letters), and when known `screen` (`pg_vendor_feedback_screen()`: `[a-z0-9_]+\.php`, at most 64), `version`, `language`, `reply_email` (valid, at most 190). Body at most 16 KB.
- Headers by `pg_vendor_feedback_request_options()`: `X-Pinegrap-Install` always, `User-Agent: Pinegrap/<version>`, `X-Pinegrap-Site` only when the switch is on. Never `X-Pinegrap-Env`, `Authorization` or a cookie; no redirect followed.
- The text is stored nowhere on the site.

## Which installation id?
- Its own: `feedback_id` in `data/problem_report.json` (32 hex), made at the first feedback, sent as `X-Pinegrap-Install`. Owner (2026-12-15): product part 235, replacing part 224 on this.
- Never the report's `install_id`: a feedback makes none, and the report switched on makes its own as before (`problem-report-send.md`).

## What does each answer do?
- `pg_vendor_feedback_answer()`: 202 sent. 400, 403, 413, 422 refused: "could not be accepted", text kept. 429: `feedback_hold_until` in the state file (Retry-After, a day when absent, 30 days at most), Send answers with the time until it passes, without a call. 500, 503, any other, no answer: "could not be sent now"; nothing is retried by itself, the person sends again.

## Privacy centre?
- `pg_vendor_feedback_transfer()` adds "Pinegrap feedback" (Contact, Messages and notes, TR) to `pg_privacy_transfers_live()` wherever the row is shown.

## How is it tested?
- `tests/vendor_feedback_test.php` with a stand-in transport; the gate test is `test_vendor_feedback_unchecked_sends_no_site`.

## Has a feedback gone end to end?
- Yes, 2026-12-13 (PR #15381): one real feedback from a sandbox (Help & Support › Feedback on Pages), marked as a test, the site switch off. No code change.
- Sent: `format` 1, `text`, `screen` `view_pages.php`, `version`, `language`; `X-Pinegrap-Install`, `User-Agent: Pinegrap/<version>`, no `X-Pinegrap-Site`. Answer 202, read as sent; only the status is read.
- The drawer closed, form reset, toast "Thank you, your feedback was sent."; clean at 1440 and 390 px, light and dark (the other three with a stubbed answer), no console error.

## What is still unseen?
- A send with the switch on (`X-Pinegrap-Site`): not sent; covered by `tests/vendor_feedback_test.php`.
- A live 400/413/422 (an empty text is never sent to the intake), a live 429 and its hold, a 5xx: covered by the stand-in tests only.
- A reply to `reply_email`: none was given.

Related: docs/memory/platform/problem-report.md, docs/memory/platform/problem-report-send.md, docs/memory/core/privacy-inventory.md
