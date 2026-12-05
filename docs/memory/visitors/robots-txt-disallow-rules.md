---
name: robots-txt-disallow-rules
description: robots.txt names no page: noindex pages get no Disallow line (#13079); which User-agent group the catch-all lines go into; the byte-identical guarantee.
module: seo, ai_crawlers
---

## Does a noindex page get a `Disallow` line?
- No, since #13079 (2026.11.0). Owner (2026-12-05): robots.txt never lists a noindex page, no per-page switch (`workflow/decisions-made-product-167.md`). `get_robots.txt.php` reads no page row and passes no page rules to `pg_robots_txt_content()`; `pg_build_robots_disallow_rules()` and `pg_tr_robots_rules()` / `pg_tr_robots_render()` are gone.
- Why: robots.txt is public. A Disallow line published unlisted addresses meant to be reached only by their link (a quote page holding a customer's name and a token, and its translated copy). And a page blocked from crawling is never fetched, so its noindex tag is never read.
- The page stays out by its `noindex` meta tag and `X-Robots-Tag` header (`page-noindex-switch.md`). Test: `tests/robots_noindex_pages_test.php`.
- An operator who wants a page uncrawled writes the rule in Additional robots.txt Content (Site Settings > SEO).

## Which `User-agent` group gets the catch-all lines?
- `pg_robots_txt_content()` still takes catch-all lines (the AI section's Content-Signal: `ai-crawlers-llms-txt.md`).
- A line belongs to the `User-agent` line above it. If the additional content already has a `User-agent: *` group, lines go into it (`pg_merge_robots_rules_into_catch_all()`), after the LAST of the consecutive `User-agent` lines that open the group; a blank line or comment between does not end the group.
- If it has none, our own group is opened BEFORE the additional content: appended after, lines would narrow to a trailing `User-agent: Googlebot` block.
- Never open a second `User-agent: *`: a primitive parser stopping at the first matching group would miss the operator's `Disallow: /`.

## Is output unchanged when nothing is added?
- With the AI section off, `robots.txt` is the operator's text and the Sitemap line, byte for byte.

## Which related traps should I know?
- The WAF never blocks `/robots.txt`: docs/memory/waf/waf-path-exemption-and-robots.md.

Related: docs/memory/visitors/page-noindex-switch.md
