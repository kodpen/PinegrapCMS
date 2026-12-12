---
name: decisions-made-product-213
description: Decisions made, product part 213 (2026-12-12): a new marketplace account still starts paused; the Connect dialog's last step says so and offers to switch the marketplace on
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-212.md`.

## How does the Marketplaces Connect dialog end? (owner, 2026-12-12, agent channel poll 110, message 1731)
- How it came up: the ease round of the Marketplaces screen (#15039) left it open. A new account is created paused on purpose and orders come in only while it is active, but the Connect dialog said nothing of it; a person connected and waited for orders.
- Why it needed him: whether connecting may start bringing orders in is a behaviour of the store.
- Owner (2026-12-12): he chose "Duraklatılmış açılsın, pencere sorsun". The account is still created paused; the dialog's last step says that orders are not brought in yet and offers to switch the marketplace on there.
- Not chosen: "Bugünkü gibi kalsın" (only a line of text in the dialog), "Hesap etkin açılsın" (orders could be read before products are matched and stock is set).

## What did the architect settle around it?
- No schema and no changed default: the account's `status` starts paused as before.
- The primary button of the last step is the drawer's own switch, "Switch this marketplace on", through the same save path; no second way to activate is written. The secondary button "Later" writes nothing.
- One switch starts everything the account has on: orders, and the sending of stock and prices. The step's line says both, as the drawer's row does; it never promises orders alone.
- A marketplace without the `pull_orders` ability gets no such step; its line "Orders are not brought in from {var:1} yet." stays.
- The step that builds it opens the screen on a sandbox and fills the PR's "Screen check".

Related: docs/memory/workflow/decisions-made-product-212.md, docs/memory/ui/marketplace-settings-ease-round.md
