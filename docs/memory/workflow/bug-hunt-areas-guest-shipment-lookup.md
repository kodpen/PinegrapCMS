---
name: bug-hunt-areas-guest-shipment-lookup
description: Bug hunt of the guest parcel lookup (track_shipment.php, 2026-12-06, PR #13861): what was read, the invisible-mark fix, what read clean, issue #13862 (limit per address only)
module: shipment_lookup
---

## What was the area, and what was read?
- Read (2026-12-06): `includes/fn/shipment_lookup.php`, `track_shipment.php`, `tests/shipment_lookup_test.php`.
- Also read: `pg_shipment_rows()`, `pg_shipment_view()`, `pg_shipment_tracking_url_clean()`, the firewall's `waf_ip_subject()`, `waf_ip_is_counted()` and `waf_rate_record()`, the marketplace and in-store order inserts, and the privacy erasure of `orders.billing_email_address`.

## What was fixed?
- A number copied from an e-mail or a chat with a zero-width space, a direction mark or a byte-order mark was read as '' and got "No order was found…". `pg_shipment_lookup_order_number()` now drops `\p{Cf}` with the spaces (PR #13861).

## What read clean?
- A wrong number and a wrong address give the same sentence, status 200 and the same single query, so neither the answer nor its timing tells which numbers exist.
- An erased order keeps a 64-hex person token (`pg_privacy_erase_tables()`) with no `@`, so it never matches. Marketplace and in-store orders carry the buyer's own address or '', never one shared placeholder.
- The tracking link only allows http(s) (`pg_shipment_tracking_url_clean()`). Every printed value is escaped, and the answer keeps only the six parcel fields.
- The limit is counted after the token check, keyed on `waf_ip_subject()` (IPv6 /64), fails open, and skips the same addresses the firewall skips. The 11th lookup gets the 429.

## Which issues were opened?
- #13862: the only limit is per visitor address. Guesses at one customer's order numbers spread over many addresses (an IPv6 /48) are never refused. A limit per e-mail or per number needs a decision.

Related: docs/memory/commerce/guest-shipment-lookup.md, docs/memory/workflow/bug-hunt.md
