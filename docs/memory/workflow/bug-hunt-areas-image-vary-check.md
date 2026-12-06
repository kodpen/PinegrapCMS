---
name: bug-hunt-areas-image-vary-check
description: Bug hunt of the WebP-through-a-CDN self-test (2026-12-06): the private address on a confirmed site, Age 0 as a hit, the Check through Cloudflare message; what read clean, what was left
---

## Which area and files?
- The self-test behind WebP at a picture's own address through a CDN or proxy: `includes/fn/image_vary_check.php`, its answer in `includes/image_negotiation.php` (`pg_image_negotiated_format()`), the Check through Cloudflare button on Cloudflare Tools (`cloudflare.php`), the job call in `job.php`. Hunted in `[iş] Bug hunt: CDN picture self-test`, after `bug-hunt-areas-image-pipeline.md` and `bug-hunt-areas-cloudflare-tools.md`.

## What was fixed?
- A confirmed site (bit 8) is tested daily; when its edge gave one copy to both readers, the private test address was answered public, so an edge that honours `private` kept it, the test stored mode `original` and visitors got the original instead of WebP until the next day. The test's addresses are now answered as they ask, bit 8 set or not (`platform/cloudflare-image-vary-rule.md`).
- `Age: 0` counted as a cache hit: Varnish adds it to every miss and pass, so a Varnish passing the test addresses let the test set the confirmation without proof. Age counts above 0; `X-Varnish` with two ids counts.
- Check through Cloudflare, verdict `not_cached`: the message said pictures go out private while the kept mode was `original` (the original is sent); it now says so.
- Tests: `tests/image_negotiation_test.php`, `tests/cloudflare_image_vary_test.php`.

## What read clean?
- The four-fetch verdict order (unreachable, not_proxied, no_webp, shared, not_cached, ok), the private verdict, the outcome table, the due rule (bits changed, daily, weekly after `not_proxied`), the state file and the System Status cache drop, the sample query (public folder, not attachment, not withheld, a made WebP; `.skip` keeps a heavier WebP from being encoded again), header parsing across redirect and proxy-tunnel blocks.

## What was left?
- `not_cached` keeps mode `original` from an earlier `shared` test, so such a site may send the original for good while its edge is never seen mixing copies: whether `not_cached` should drop `original` is a behaviour question, not changed in a hunt.
- The test fetches `https://` without following redirects: a site whose own address redirects (www, another host) reads `unreachable` with the HTTP status shown.
- A CDN that ignores the query string in its cache key answers the fresh test address with the plain address's copy; the test then reads `no_webp` and the message points at the server.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/cloudflare-image-vary-rule.md
