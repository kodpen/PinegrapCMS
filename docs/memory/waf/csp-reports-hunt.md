---
name: csp-reports-hunt
description: Bug hunt of the CSP reporter, its store and the built-in policy header (2026-12-17): what was fixed, what read clean, what was left
---

## What was fixed?
- Reports sent in the Reporting API shape (`application/reports+json`, from a policy with `report-to`) were dropped; `waf_csp_report_parse()` now reads them beside the `csp-report` shape.
- A field cut at 120/160 bytes could split a UTF-8 character; `json_encode()` then failed and the store was rewritten empty. `waf_csp_report_cut()` cuts on a character boundary, and a failed encode leaves the file as it was.
- `waf_csp_report_read()` read the file without a lock and could list nothing while a report rewrote it; it takes a shared lock and skips malformed entries.
- A policy naming a source such as `https://report-uri.com` got no `report-uri`, because the check looked for the word anywhere; only a directive name counts now (`waf_csp_policy_finish()`).
- Only CR/LF were folded in an operator policy; a NUL or other control character made PHP drop the header. All are folded now.

## What read clean?
- Every report field on the Firewall Log screen goes through `h()`; the list shows 100 groups and says so when it cuts.
- The store is bounded (500 groups, 14 days, 16 KB body) and written under `LOCK_EX`; a corrupt file starts over empty.
- One policy header is sent: `Content-Security-Policy` in Enforce, `Content-Security-Policy-Report-Only` in Report Only, none in Off. No nonce is used, so none can be reused.

## What was left?
- `csp_report.php` has no per-address rate limit: the counters need the database, which the endpoint keeps out of by design (`waf-csp-builtin-and-reporter.md`). The group cap keeps a flood bounded.

PR: #PRNUM
