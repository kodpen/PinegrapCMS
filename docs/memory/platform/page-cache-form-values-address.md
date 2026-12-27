---
name: page-cache-form-values-address
description: form_values.php, which hands a kept page's forms their token: whom it answers, which host names count, what it refuses, its limit of 240 a minute an address (PR #21718)
module: page_cache_forms
---

## Whom does form_values.php answer?
- A POST from a page of the host it is sent to: `pg_request_same_origin()` (`request_scheme.php`; the cookie notice's rule is the same function). `Sec-Fetch-Site: same-origin` decides; a browser that does not send it needs an `Origin` whose host and port are the request's own `Host`.
- Which host names count: that one alone. No list is read: the configured host, the name without www, a sibling name or another port get 403, though the same installation answers there. A page asks the host it was opened on, so nobody honest meets it.
- A GET (405) or another origin (403) is refused before the session opens (`PG_NO_SESSION`); `init.php` still runs, so the firewall counts it. No CORS header is sent.
- It gives what drawing any page gives: the session's token. A session it starts holds nothing personal, so the visit's next pages still come from the cache.
- A signed-in person's call empties no cache (`pg_page_cache_request_dirties()`).

## What is its limit?
- Bucket `form_values`, 240 a minute an address (`WAF_FORM_VALUES_RATE_LIMIT`), never the sensitive or the general allowance (`waf_counted_alone()`): a 429 without running it, no offence. `waf_rate_small_bucket()` is shared with the walk-in queue's read. Firewall off or in Monitor mode: no limit, as for any page.

Related: docs/memory/platform/page-cache-form-values.md, docs/memory/waf/waf-queue-status-bucket.md
