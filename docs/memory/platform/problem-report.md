---
name: problem-report
description: Start file of the site problem report and Send feedback: what the owner decided, what a report holds and never holds, the rules every part keeps, which file holds what, what is still open
---

## What is it?
- A daily report a site sends to Kodpen: a counted summary of its own error records, no personal data. A setting of every site, beta or not: a new site is asked at installation, ticked (`problem-report-at-install.md`); a site never asked is off, and so are hosted and demo mode.
- Beside it the panel's Feedback row sends a person's written feedback (`send-feedback.md`).

## What did the owner decide?
- Owner (2026-12-02): a report from the sites shows what to fix; not only beta sites, every site's data helps the product.
- Owner (2026-12-02): two choices of who a report names, anonymous or with the Hostname.
- Owner (2026-12-04): the question is asked on every site where the Update Channel is set, and Send it as opens on Anonymous (`workflow/decisions-made-product-155.md`).
- Owner (2026-12-28): it starts ticked at installation, and the person may untick it; sites that exist keep their setting.
- Owner (2026-12-12): nothing of the Kodpen API's own side is written in this repository, only what the site sends and how it reads the answers (`workflow/decisions-made-product-220.md`).
- Owner (2026-12-13): a report is kept 90 days, no IP address is stored, switching off erases nothing sent; nobody opens a `bug` issue from a report for now (`workflow/decisions-made-product-221.md`, `workflow/problem-report-reader-rule.md`).
- Owner (2026-12-13): no "Report this error" button; the account menu's Feedback row opens Send feedback and the Microsoft form goes (`workflow/decisions-made-product-224.md`).

## What does a report hold?
- JSON of counted signatures, never raw log lines: environment, PHP and panel JavaScript error signatures, slow panel screens, stopped jobs, the failed upgrade step, alert codes, the integrity result (`problem-report-summary.md`, `problem-report-js-errors.md`).
- Never: an IP address, user id, e-mail address, name, session or cookie, query string, visitor page address, form or POST content, SQL values, order or customer data, the licence key, an API key, the server's full path.
- Anonymous: a random installation id, no Hostname, no licence key. It widens decision 16 of `vendor-api-decisions.md` (only the basic inventory goes out) for a site whose switch is on.

## What binds every part?
- Never in a visitor's request: the general job's daily pass or Send now only; a failed send waits for the next day and never reaches a page.
- The site's owner sees the report as it will be sent, downloads it, switches it off at any time.
- The repository is public: an issue made from a report never names a site (`workflow/problem-report-reader-rule.md`).
- PHP 7.1, no library; only the end of a log is read.

## Which file holds what?
- The summary and the Problem report card: `problem-report-summary.md`; panel JavaScript errors: `problem-report-js-errors.md`, `core/panel-js-errors.md`.
- The choice, state file, daily pass, headers and each answer: `problem-report-send.md`; the question and consent words under Update Channel: `problem-report-question.md`; the installer's: `problem-report-at-install.md`; the first live send: `problem-report-send-check.md`.
- The first reports read as a whole: `problem-report-first-reading.md`.
- Send feedback: `send-feedback.md`. The intake on the Kodpen API is the vendor's own work, done in its own repository.

## What is still open?
- Has one feedback gone end to end? No. The owner says in the agent channel when the feedback intake answers; then one real feedback is sent from Help & Support › Feedback on a sandbox and `send-feedback.md` records the answer.
- A live 429 and the daily pass on a real cron are unseen (`problem-report-send-check.md`).
- Who opens a `bug` issue from a report? Nobody for now.

Related: docs/memory/platform/problem-report-send.md, docs/memory/platform/send-feedback.md, docs/memory/workflow/problem-report-reader-rule.md
