---
name: site-problem-report-steps
description: Steps SR1 to SR6 of the site problem report plan: the summary and its preview, the Kodpen API's intake, consent and the daily send, panel JavaScript errors, the reader's rule
---

## Where is the plan?
- `site-problem-report.md`. SR1 goes when the architect gives it out; SR2 to SR6 wait until the owner opens them (`workflow/after-launch-roadmap.md`).

## Which steps?
- SR1. The summary and its preview, nothing sent: pure functions that read the records, fold messages and count signatures, with tests; a card under Site Settings › Updates and maintenance showing the report, with Download JSON. Gate: a log seeded with an e-mail address, an IP address and a full path gives a clean report (a test). No schema.

- SR2. The Kodpen API's intake (the vendor's repository): `POST /v1/reports`, a schema check, a daily limit, keeping and erasing; shared vectors under `tests/fixtures/vendor_api/`; the list in the vendor's panel. Gate: one report end to end on the vendor's docker API.

- SR3. Consent and the daily send: a `config` column, default off (asked first, Fixed rules 5); the question and the identity choice where the Update channel is set; the general job's daily pass and its wait after failures; the Last sent line and Send now; the transfer's row for the Privacy centre (`core/privacy-inventory.md`); the settings text. Gate: one site sends for seven days.

- SR4. Panel JavaScript errors: a standalone collector in the mould of `csp_report.php` (`waf/waf-csp-builtin-and-reporter.md`), counted per signature in a file; listeners for `error` and `unhandledrejection` in the panel, at most ten sends a session; shown on Site Log and carried by the report.

- SR5. The reader's rule (memory only): how a signature becomes a `bug` issue with a `beta-report` label, what is left out as a server's own fault, when a signature counts as fixed (not seen for seven days after the build that carries its fix).

- SR6. Later: Report this error on a Site Log line; a Send feedback button that adds the screen and the build, for faults that log nothing.

## What order?
- SR1 first; SR4 needs no server and may go beside it. SR3 after SR1 and SR2. SR5 after SR3.
