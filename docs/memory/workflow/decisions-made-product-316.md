---
name: decisions-made-product-316
description: Decisions made, product part 316 (2026-12-23): a subscription keeps a delivery address chosen from the customer's address book; a renewal's receipt goes to the account's current e-mail
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-315.md`.

## Which address does a subscription's renewal go to? (owner, 2026-12-23, agent channel poll 393, message 6140)
- Before: a customer with a monthly delivery moved and changed their address in My Account; the renewal orders still went to the first order's address and the receipt to the old e-mail. No screen showed which address a subscription ships to (#18856, tried on a sandbox).
- Owner (2026-12-23): "Abonelik adresini tutar, değiştirilebilir". Not chosen: as today with the address only shown; the newest address-book entry taken without asking.
- So: a subscription keeps a delivery address. The customer chooses it in My Account, the shop on the Subscriptions screen, from the customer's address book; renewal orders go to it.
- A renewal's receipt goes to the account's current e-mail, whether an address was chosen or not.
- A subscription with no choice uses the first order's address, as before. Nothing is filled in backwards.
- An address that changes the tax changes the amount only by the notice sent 14 days ahead (`commerce/subscriptions-price-notice.md`, `commerce/subscriptions-renewal-tax-rate.md`).
- The column it needs: `decisions-made-schema-88.md`. The steps: `plans/subscription-address.md`.

## What did the architect settle inside it? (architect, 2026-12-23)
- A chosen entry that was deleted, or is no longer the customer's own, falls back to the first order's address, and both screens say so.
- A chosen entry that was corrected gives the renewal its corrected text: the choice is the entry, not a copy of it.
- The billing address stays the first order's. Why: the owner was asked about the delivery address and the e-mail only.
- The API and its MCP tool show and change the address as the screens do. Pinegrap AI has no subscription move yet: it is a row of the parity register (`decisions-made-product-272.md`).

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-account.md
