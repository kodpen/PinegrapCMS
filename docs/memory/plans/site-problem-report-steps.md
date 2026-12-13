---
name: site-problem-report-steps
description: Steps SR1 to SR6 of the site problem report plan: the summary and its preview, the Kodpen API's intake, consent and the daily send, panel JavaScript errors, the reader's rule, Send feedback
---

## Where is the plan?
- `site-problem-report.md`. The owner opened it on 2026-12-04. Its holder, the architect, marks lines `free`: a step is a coordinator's to give out only once its line carries that word.

## Which steps?
- SR1 (`free`). The summary and its preview, nothing sent: pure functions that read the records, fold messages and count signatures, with tests; a card under Site Settings › Updates and maintenance showing the report, with Download JSON. Gate: a log seeded with an e-mail address, an IP address and a full path gives a clean report (a test). No schema.

- SR2. The Kodpen API's intake, in the vendor's private repository. Nothing of it is written here (`workflow/decisions-made-product-220.md`).

- SR3a (`free`). The switch and the send: the choice in the `config_text` row `problem_report` (none or 0 off, 1 anonymous, 2 with the Hostname), no column (`workflow/decisions-made-product-155.md`); the choice on the Problem report card; the installation id; the general job's daily pass and its waits; "Last sent" and "Send now". The call: `site-problem-report-send.md`. Gate: every answer of that file under test with a stand-in. Screen step.

- SR3b. The question and the words, after SR3a: the question and the identity choice where the Update channel is set, opening on anonymous; the consent text (90 days, no IP address, nothing erased on switching off); the transfer's row for the Privacy centre (`core/privacy-inventory.md`). Screen step.

- SR4 (`free`). Panel JavaScript errors: a standalone collector in the mould of `csp_report.php` (`waf/waf-csp-builtin-and-reporter.md`), counted per signature in a file; listeners for `error` and `unhandledrejection` in the panel, at most ten sends a session; shown on Site Log and carried by the report.

- SR5 (`free`). The reader's rule, memory only (`workflow/problem-report-reader-rule.md`): reports are read on the vendor's side and nobody opens a `bug` issue from one for now (`workflow/decisions-made-product-221.md`).
  When a session here is handed a report's fault: one issue per signature, searched for first; it carries the signature, the count, the version and the screen, never a site, a Hostname, an installation id or the report's raw text. Nothing of the vendor's own side is written (`decisions-made-product-220.md`).

- SR6 (`free`). Send feedback: the account menu's Feedback row opens a window in the panel and the Microsoft form goes; no "Report this error" (owner 2026-12-13, `workflow/decisions-made-product-224.md`). The window, the call and each answer: `site-problem-report-feedback.md`. Screen step.

## What order?
- SR1 and SR4 go now, side by side: neither sends anything nor changes the schema.
- SR2 is given out by a coordinator the owner assigns, with access to the vendor's repository; never by a worker of this one.
- SR3a goes now: the owner passed on the call before the intake is open (`workflow/decisions-made-product-221.md`); one report end to end is checked once he says the intake answers. SR3b after SR3a. What both asked of the owner is answered (`workflow/decisions-made-product-155.md`, `-221.md`). SR5 and SR6 go now; SR6 is tested with a stand-in until the owner says the feedback intake answers.
