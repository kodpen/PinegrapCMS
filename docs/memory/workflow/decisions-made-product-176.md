---
name: decisions-made-product-176
description: Decisions made, product part 176 (2026-12-06): the guest parcel lookup also limits failed lookups per e-mail address, 10 in 24 hours; what the architect settled around it
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-175.md`.

## Are guesses at a customer's order number limited when they come from many addresses? (owner, 2026-12-06, agent channel poll 56, message 798)
- Found by a bug hunt (#13862): the guest parcel lookup (`track_shipment.php`) was limited only per visitor address, 10 lookups an hour. Order numbers run in sequence, so someone who knows a customer's e-mail could guess that customer's order numbers from many addresses and see the parcel's carrier and tracking number.
- Asked with three ways, with the cost named: a limit per e-mail lets a third party close a customer's guest lookup for a time by wrong guesses on purpose; the customer still has the link in the shipping e-mail and the order page of the account. Owner: "E-posta başına sınır".
- Not chosen: "Kilit yok, sonuç e-postayla" (past the limit nothing on screen, the tracking details sent to the order's e-mail address; a new e-mail and its sending); "Olduğu gibi kalsın".
- Decided: failed lookups are counted per e-mail address too, 10 in 24 hours. Past it every lookup naming that e-mail is refused until the window ends, a right pair too; the sentence says nothing about which orders exist and points to the shipping e-mail's link and the account.

## What did the architect settle around it? (architect, 2026-12-06, agent channel message 802)
- Only failed lookups count, and a success clears nothing: one known order must not reset the count for guesses at another.
- No counter per order number: it would let anyone close every number of a shop.
- The IPv6 subject stays the /64 on this page, as everywhere (`waf/waf-ip-subject-ipv6-64.md`); the per-address limit and its exemptions stay.
- Logged as the address limit is, with a rule name of its own; no offence registered; works with the firewall off and fails open (`commerce/guest-shipment-lookup.md`).
- Left open on purpose: guesses spread over many different e-mail addresses are held only by the per-address limit.

## What does it change for running sites?
- No schema; the counter is a `waf_rate` scope. A customer whose e-mail was named in 10 failed lookups within a day is refused on that page until the window ends.

Related: docs/memory/workflow/decisions-made.md, docs/memory/commerce/guest-shipment-lookup.md, docs/memory/waf/waf-login-throttle.md
