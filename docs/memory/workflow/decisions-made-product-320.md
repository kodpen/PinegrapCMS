---
name: decisions-made-product-320
description: Decisions made, product part 320 (2026-12-23): a new installation keeps cards on with no gateway and starts with safe security settings; a card order with no gateway reads "Card to be charged"
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-319.md`.

## Does a new shop take card orders before a gateway is connected? (owner, 2026-12-23, agent channel poll 398, message 6347)
- Why asked: a new installation has "Credit/Debit Card" on with no gateway, so the shop charges the card by hand; such an order read "Paid" (#18980).
- Owner (2026-12-23): "Bugünkü gibi kalsın". Not chosen: cards off until a gateway is connected; a setting of its own for cards run by hand.
- So the default stays and the launch list keeps its line. What is fixed is the reading, below.

## How does a card order with no gateway read? (architect, 2026-12-23, #18980)
- It is not paid: its state reads "Card to be charged" and it waits as an unpaid bank transfer does, until staff mark it paid. The sweep of abandoned orders leaves it.
- An order made before the update reads as it did: the rule holds from a moment kept on the site, not from an order number (an order's number is given when its cart opens).

## Which security settings does a new installation start with? (owner, 2026-12-23, agent channel poll 399, message 6350)
- Why asked: System Status scored the installer's own defaults as problems on a site nobody had touched yet.
- Owner (2026-12-23): "Güvenli ayarlarla başlasın". Not chosen: the defaults stay and an untouched setting reads as a notice; as before.
- A new installation writes: strong passwords on, the password hint off, the firewall in monitor mode. The installer's Administrator step asks the password by the strong password rule, an unattended installation too.
- A running site is not changed: no upgrade step. System Status reads as before.

## What are the architect's settlings on the security defaults?
- Strong passwords on a new installation hold for shoppers' accounts too: one rule a site (`core/password-min-length.md`).
- The unknown-bot filter is on (`block_unknown_bots` 1), as the poll's option named it; in monitor mode it only records, and System Status reads monitor mode in yellow.

Related: docs/memory/core/password-min-length.md, docs/memory/waf/README.md
