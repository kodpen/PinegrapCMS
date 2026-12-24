---
name: visitor-counter-dedup-key
description: Why http_referer is not part of the visitor dedup key in init_tracking(), how the visitor IP is resolved, and the defensive user_agent column probe (2026.2.5).
---

## Why is `http_referer` not in the dedup key?
- `init_tracking()` runs a "same visitor in the last 30 minutes?" query that only clients WITHOUT cookies reach, i.e. almost entirely automated traffic. Such a client sends a different referer on every page, so the match never held and EVERY request opened a new visitor row. One scraper walking a blog made tens of thousands of "visitors", which is why the site counter ran far ahead of Google Analytics (GA is JavaScript-based and counts no bots).
- Campaign separation still works: `tracking_code` and `affiliate_code` stay in the key, and a request with utm tags, or with a medium beside its code, matches only a visit of the same source, medium and campaign (`pg_visitor_same_visit_query()`, #19052, #19620).
- A new browser's first request has no session either, so it reaches the query too: people behind one address with the same code share a visit (`campaign-channels-hunt.md`).
- `http_referer` is still WRITTEN to the record, it is just not a matching criterion.
- Several rows can match, so the query has `ORDER BY stop_timestamp DESC LIMIT 1` (most recent active record wins).

## How is the visitor IP resolved?
- With `waf_client_ip()`. Behind a CDN `REMOTE_ADDR` is the edge server and all visitors collapsed into a few addresses. With no trusted proxy defined it returns `REMOTE_ADDR`, so plain hosting behaves exactly as before.
- Stored as `INET_ATON()`: an IPv6 visitor is 0, and so is a visit whose address the cleanup took out after `config.visitor_ip_days` (`visitor-ip-early-removal`).

## How is an IPv6 visitor's visit found again? (#19059)
- By `visitors.ip_match`: the first 8 bytes of an HMAC-SHA256 of the address under `ENCRYPTION_KEY` (`pg_visitor_ip_match()`), with the same codes, tags and 30 minutes; never by `ip_address = 0`. Before, all IPv6 visitors matched each other. Owner (2026-12-23, poll 410): "Eşleştirme sütunu eklensin".
- IPv4, also written `::ffff:1.2.3.4`, leaves the column NULL and is matched by `ip_address`.
- The digest leaves on the first request that comes back with the visit in its session (`pg_visitor_visit_returned()`, written with the page view, no query of its own) and with the address in `pg_visitor_ip_clear_sql()`. Erasing a person finds no `visitors` row, so nothing goes there. No screen, export or API shows it.
- Without the column (`pg_visitor_ip_match_ready()`) or a site key an IPv6 visitor is counted as before.

## How is the `user_agent` column written?
- With a defensive probe (`waf_table_has_column`): on an install with new code but un-upgraded DB the page view does not error, the column is silently skipped.

Diagnostic queries: `docs/ziyaretci-sayaci-teshis.sql`
