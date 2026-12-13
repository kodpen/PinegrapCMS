---
name: site-problem-report
description: Plan (owner 2026-12-02, opened 2026-12-04): an opt-in problem report a site sends to the Kodpen API, a counted summary of its own error records with no personal data
---

## What is asked?
- Owner (2026-12-02), on catching the faults of the beta: "beta sürecindeki sitelerden direkt bir rapor ile tüm sorunları ve neyi düzeltmemiz gerektiğini tespit edecek bir mekanizma olmalı mı değerlendirelim".
- Owner (2026-12-04) opened it before the launch: "Eklenti kanca ve Claude kanca ve github disindakilere hemen yapalım" (`workflow/decisions-made-product-154.md`). On 2026-12-02 he had put it after the launch, SR1 apart.
- Owner (2026-12-02): not only beta sites: "beta olmayan sitelerden de alınan veriler ürün geliştirme için çok kaliteli olabilir". The report is a setting of every site.
- Owner (2026-12-02), of who a report names: "seçenek olarak anonim ve alan adı bilgisi de dahil et seçeneği eklenebilir kurallara göre oynamak gerek". Two choices, anonymous or with the Hostname.

## What is there today?
- A site records what a report needs: `data/temp/php_errors.log` (`core/error-reporting.md`), `perf_stats` (`platform/performance-monitor-cost.md`), operations alerts (`platform/ops-alerts.md`), `data/temp/upgrade_last.json` (`release/upgrade-runner-behavior.md`), the build in `data/update_build.json` (`platform/update-beta-builds.md`), the integrity result (`core/file-integrity-check.md`).
- None of it leaves the site. Licence and update checks send the Hostname, the server's address and the versions only (`platform/vendor-api-client.md`). "Only the basic inventory goes out" is decision 16 of `platform/vendor-api-decisions.md`; this plan widens it for a site that switches the report on.
- Nothing records a JavaScript error of the panel, and no record names a slow query.

## What does a report hold?
- A JSON of counted signatures, never raw log lines: the environment (versions, build, `git_ref`, PHP limits), PHP error signatures, panel JavaScript error signatures, slow panel screens by script, stopped jobs by code, the failed upgrade step with its MySQL error number, alert codes with counts, the integrity result.
- A signature is the error type, the folded message, the file under `pinegrap/` and the function; the line is kept beside it, not in it. Folding replaces numbers, quoted values and server paths: `Duplicate entry 'a@b.c' for key 5` goes out as `Duplicate entry '?' for key N`.
- Never in it: an IP address, a user id, an e-mail address, a name, a session or cookie, a query string, a visitor page's address, form or POST content, SQL values, order or customer data, the licence key, an API key, the server's full path.

## What binds every step?
- Off by default. The site's owner switches it on, sees the last report as it will be sent, downloads it, and switches it off at any time. Off in hosted and demo mode.
- An anonymous report carries a random installation id, no Hostname and no licence key.
- Owner (2026-12-04, `workflow/decisions-made-product-155.md`): the question is asked on every site where the Update channel is set, and the identity choice opens on anonymous.
- It never runs in a visitor's request: only the general job's daily pass or the Send now button. A failed send is tried the next day and never reaches a page.
- The repository is public: an issue made from a report never names a site.
- PHP 7.1, no library; only the end of the log is read, as `error_spike` does.

## What is open?
- Who opens the `bug` issue: nobody for now (`workflow/decisions-made-product-221.md`); SR5 writes the reader's rule. SR6: the owner's.
- The intake is not open yet; the owner tells the agent channel when it answers. The site's side of the call: `site-problem-report-send.md`.
- The Kodpen API's side is in Kodpen's private repository and is the vendor's to decide there: nothing of it is written here (owner 2026-12-12, `workflow/decisions-made-product-220.md`).

## Which steps?
- `site-problem-report-steps.md`. Claim as `[plan:site-problem-report] <step> — <topic>`.
