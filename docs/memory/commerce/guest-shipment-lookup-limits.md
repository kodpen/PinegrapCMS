---
name: guest-shipment-lookup-limits
description: Guest parcel lookup limits: 10 lookups/hour per visitor address (shiplookup) and 10 failed lookups/day per e-mail (shipmail, #13862) in waf_rate, 429 + Retry-After, logging, exemptions
module: shipment_lookup
---

## How is it limited per visitor address?
- Every POST that passed the token check is counted with `waf_rate_record()` under scope `shiplookup` per `waf_ip_subject()`, one-hour fixed window starting on the hour, `PG_SHIPMENT_LOOKUP_LIMIT` 10: the 11th is refused with 429 + `Retry-After` until the window ends (`pg_shipment_lookup_retry_after()`; before the parcel lookup hunt it always said 3600), `waf_log_event('rate', 'rate-shipment-lookup', …)` and a `DENY rule=rate-shipment-lookup` line. No offence registered.
- As with the firewall's own limits (`waf_ip_is_counted()`), private/reserved addresses, Trusted Proxies and a standing unlisted public proxy (`waf_ip_is_unlisted_proxy()`, `waf/waf-unlisted-public-proxy.md`) are not counted (`pg_shipment_lookup_address_counted()`): behind such a proxy every visitor would share one bucket. Fails open; works with the firewall off.
- Before #13393 a standing unlisted public proxy was counted: behind it, ten lookups an hour from all customers together got every later customer "Too many requests from your address".

## How is it limited per e-mail address?
- Failed lookups are counted per e-mail address (#13862): scope `shipmail`, subject `e|` + `pg_shipment_lookup_email()`, fixed 24-hour window (`PG_SHIPMENT_LOOKUP_EMAIL_LIMIT` 10, `PG_SHIPMENT_LOOKUP_EMAIL_WINDOW` 86400, listed in `waf_rate_long_scopes()` so the sweep keeps it).
- With 10 failures counted, every lookup naming that e-mail is refused before the order is read, right pair or not: 429, `Retry-After` until the window ends, `waf_log_event('rate', 'rate-shipment-lookup-email', …)` and a `DENY rule=rate-shipment-lookup-email` line, no offence.
- Why: the visitor-address limit alone let guesses of one customer's sequential order numbers be spread over many IPv6 /64s or proxies. The refusal sentence ("Too many unsuccessful lookups with this e-mail address…") names no order and points to the shipping e-mail's link and the account's order page.
- Only a not-found lookup counts (`pg_shipment_lookup_email_failed()`); a success clears nothing; no counter per order number; the visitor-address exemptions do not apply to it. Works with the firewall off; a failed counter read or write never refuses. Accepted: anyone can use up a customer's e-mail allowance for the day; the shipping e-mail's link and the order page still work.
- Owner and architect (2026-12-06): per-e-mail failures only, 10 a day; IPv6 subject stays the /64.

Related: guest-shipment-lookup.md
