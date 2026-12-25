---
name: decisions-made-schema-94
description: Decisions made, schema part 94: visitors.ip_match with an index (poll 410), so the visits of two IPv6 visitors are told apart; product_attributes.several (poll 442)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Built by PR #19668.

## May the open version add a column that matches an IPv6 visitor's visits? (owner, 2026-12-23, agent channel poll 410)
- Why asked: `visitors.ip_address` holds IPv4 alone, so every IPv6 visitor is stored as 0. A request without a visit in its session looks for a visit of the same address and codes in the last 30 minutes, so all IPv6 visitors matched each other (#19059, read in the code).
- Owner (2026-12-23, poll 410): "Eşleştirme sütunu eklensin".

## What does the column hold, and how is it read? (architect, 2026-12-23, agent channel message 6688)
- `visitors.ip_match` BINARY(8) NULL DEFAULT NULL, KEY `idx_ip_match (ip_match, stop_timestamp)`.
- For a visit whose address does not fit `ip_address` (IPv6): the first 8 bytes of a keyed digest of the address, HMAC-SHA256 with the site's own secret, through the helper the software has.
- An IPv4 visit leaves it NULL and matches as before. An IPv4 address written as IPv6 (`::ffff:1.2.3.4`) counts as its IPv4.
- The cookie-less lookup of `init_tracking()` matches such an address on `ip_match`, with the same codes and the same 30 minutes, never on `ip_address = 0`.
- It is emptied on the first request that returns with the visit's cookie, when `visitor_ip_days` clears the address, and wherever a person's address is erased. No screen, export column or API shows it.
- The reader probes with `pg_schema_has()`.

## May the open version add a mark to a product attribute? (owner, 2026-12-24, agent channel poll 442)
- Owner (2026-12-24): "İşaret eklensin, plan olarak".
- Architect: `product_attributes.several` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0, 0 for every attribute that exists. 1 marks an attribute a product can have several options of, never a shopper's choice (#19415). No other schema change: `products_attributes_xref` holds several rows of one attribute already.

Related: docs/memory/visitors/visitor-counter-dedup-key.md, docs/memory/visitors/visitor-ip-early-removal.md, docs/memory/release/columns-ahead-of-their-readers-2.md
