---
name: bug-hunt-areas-cloudflare-tools
description: Bug hunt of Cloudflare Tools (2026-12-06): answer checks, analytics cards, DNS dialog, WebP Cache Rule; what was fixed, what read clean, what was left
---

## Which area and files?
- Cloudflare Tools: `cloudflare.php` and `includes/fn/cloudflare_tools.php`, with the tests `tests/cloudflare_*_test.php`. Hunted in PR #13912 `[iş] Bug hunt: Cloudflare tools`, after #13080, #13082 and #13452.

## What was fixed?
- Edit Record cleared the record's comment and tags: Cloudflare's PUT overwrites the whole record. The record is read first and they are sent back (`cloudflare-dns-dialog.md`).
- A zone with more than 100 DNS records listed only the first 100; every page is read now (`cloudflare-dns-dialog.md`).
- The Zone Logs default range used the site's time zone: a site west of UTC lost the audit and firewall events after UTC midnight (`cloudflare-tools-read-dates.md`).
- After Add Record, Edit Record or Delete on a Custom analytics period, the cards showed 30 days under the Custom tab with empty dates: the three forms did not post the period.

## What read clean?
- `pg_cloudflare_answer_failed()`, `pg_cloudflare_answer_reason()` and the token refusal stop; the switch reads and their disabled state; the analytics totals, the dash on a failed read and the uniques fallback; the audit log's before date; the WebP Cache Rule plan (create, add, update, none, failed) and the rule's current check; the DNS dialog's disabled groups, MX priority and TTL option; escaping of the record, audit and firewall tables.

## What was left?
- The "All Time" preset asks 501 days; whether a plan's GraphQL retention refuses it could not be checked without a live zone. A refusal shows its reason under the cards, so nothing is shown wrong.
- The firewall read takes 50 groups in Cloudflare's order, not the newest first; an `orderBy` could not be checked against the live schema here.
- Turning Under Attack Mode off sets the security level to medium whatever it was before: a behaviour, not changed in a hunt.
- Unique Visitors from the daily fallback is a sum of daily uniques, so a visitor of two days counts twice: the label and the source are a product question.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/cloudflare-dns-dialog.md, docs/memory/platform/cloudflare-tools-read-dates.md
