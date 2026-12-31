---
name: decisions-made-product-487
description: Decisions made, product part 487 (2026-12-30, owner poll 13602): the seven automatic e-mails no flow could start get flow starts before 2026.11.0 is cut; no door back to the profile screen
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-486.md`.

## How are the seven automatic e-mails without a flow start set up? (owner, 2026-12-30, poll 13602)
- Before: Owner (2026-11-12, #8961, "M2b" in `decisions-made-product-47.md`): automatic sends are flows and the profile screens go. Seven profile actions had no flow start (cart left, review request, product ordered, store credit ending, bought access ending, subscription price changed, subscription changed); the architect had left them to a later plan (`core/campaign-profile-flow-gaps.md`).
- How it came up: the user documentation's writer found that on a site with no campaign profile left the profile screens lead to Automatic sends, so the panel could not set these seven up; a flow's e-mail could not carry a subscription's card or confirm link either.
- The ways offered: the profile screen stays open for these e-mails and they move to flows after the cut (recommended); flows learn these kinds before the cut; nothing changes but the link of the Subscriptions list's warning.
- Owner: "Akışlar bu türleri de öğrensin, kesimden önce".
- Decided: each of the seven gets a flow start in 2026.11.0, a flow's e-mail fills their fields and the two subscription links, and their profiles convert as the others did. No door back to the profile screen is added. Plan `plans/profile-actions-flow-starts.md`.
- Not asked: the booking reminder, the one action still made as a profile (Settings › Bookings › Messages).
- Running sites: a profile of these actions keeps sending until its chain converts; a chain converts whole or stays whole (`core/campaign-profile-flow-switch.md`).
