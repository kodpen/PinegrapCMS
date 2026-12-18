---
name: geo-list-hunt
description: Second bug hunt of the IP to country list (2026-12-18, #16243): two faults fixed, the issue opened (#16244), what read clean, what was left
---

## What did the hunt read?
- `includes/geo.php`, `includes/fn/geo.php`, the general job's `geo_db` part, the firewall's country restriction and its settings card and save, the language redirect, markets, audience conditions and visitor tracking (`includes/fn/seo.php`). The first hunt: `visitor-location-hunt.md`.

## What did it fix (#16243)?
- "Also refuse a request whose country is not known" refused loopback, private and reserved addresses: `waf-country-restriction.md`.
- A refresh stopped mid-way left its download and half-built pair in `data/geo` for good: `geo-db-leftover-sweep.md`.

## What became an issue?
- #16244: Visitors › Overview and the Visitor map card show countries placed by DB-IP's list without the credit its CC BY 4.0 licence asks for; only the Firewall and Languages settings carry it.

## What read clean?
- IPv6 compressed forms, IPv4-mapped addresses (`waf_client_ip()` gives plain IPv4) and zone ids (not public, no lookup); the range ends and holes; the binary search reads about twenty records, never the whole list.
- A download cut short: cURL reports a short body (error 18) or a full disk (error 23) and the database there is kept; a reply that is no list builds fewer than 1000 records and is refused.
- The edge headers are believed only from a trusted peer; X-Forwarded-For is walked from the right past trusted proxies.

## What was left?
- The Firewall save fetches the database (at most once in 12 hours) when the country restriction is saved while the firewall itself is off, though nothing reads it then. One download per save; not fixed.
