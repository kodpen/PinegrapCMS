---
name: cloudflare-tools-failed-reads
description: Cloudflare Tools says why a Cloudflare read or action failed: unread zone switches disabled, the analytics reason, Cloudflare's text on every failed action
module: cloudflare_tools
---

## How does the page tell a failed Cloudflare answer?
- `pg_cloudflare_answer_failed($answer, $graphql)` in `includes/fn/cloudflare_tools.php` (loaded by `cloudflare.php` only). REST fails on a status other than 200 or `success` false; GraphQL also fails on an `errors` list or `data` null, because Cloudflare sends a GraphQL refusal (no Analytics permission, a range the plan does not cover) as HTTP 200.
- `pg_cloudflare_answer_reason()` gives a translated sentence for the errors a site meets most (`pg_cloudflare_known_reason()`), else Cloudflare's `errors[0].message`, else the HTTP status, else "Cloudflare did not answer." (timeout). It is not escaped; callers use `h()`.
- Known (#13080, the first live beta site showed them in English): rate limit (code 971 or 10429, HTTP 429, "rate limit" in the text), token unknown (1000, 6003, 6111, 9109 unless it names a permission, "Invalid access/API Token"), token refused (10000, any other 9109 such as "Unauthorized to access requested resource", "Authentication error"), zone or account ID unknown (7003). Matched on the message too, as a GraphQL error has no numeric code. Any other error keeps Cloudflare's own text.
- Every failed action and the DNS read print this reason; none prints `errors[0].message` itself (`test_cloudflare_answer_reason_known_errors`). The token and zone sentences send the reader to Connections › Cloudflare, where they are saved (`cloudflare-connection.md`).
- A refused token stops the page's other calls: `cloudflare-tools-token-refused.md`.

## What happens when a zone setting cannot be read?
- The three setting reads (development mode, security level, Always Use HTTPS) run in one loop before the `mark_error` loop: a failed one adds "{var:1} could not be read: {var:2}" to `$permission_errors` and its switch is drawn `disabled` with "Could not be read from Cloudflare." in its row. Before, it fell back to Off/medium silently, so a site in Under Attack mode looked off.

## The Traffic figures?
- `cf_read_analytics()` sends the three GraphQL reads once before the print (the old `getCloudflareAnalytics()` sent them five times, after `output_errors()`), `pg_cloudflare_analytics_totals()` sums them and keeps the reason; `pg_cloudflare_analytics_card()` prints a dash for a failed read and the reason goes under the figures. Visitors fail only when both the adaptive read and its daily fallback fail.

## Failed actions?
- Delete record, the three switches and Clear Cloudflare's cache append `h(pg_cloudflare_answer_reason($resp))`, as Add and Edit Record do.

Pinned by `tests/cloudflare_failed_reads_test.php`.

Related: docs/memory/platform/cloudflare-tools-read-dates.md, docs/memory/platform/cloudflare-dns-dialog.md, docs/memory/ui/site-log-action-lines.md
