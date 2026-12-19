---
name: decisions-made-workspace-85
description: Decisions made, workspace part 85 (2026-12-19): an agent needs a person's approval to change a contact's member link or expiry date and a product's stock tracking or backorder setting
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Which changes of an agent wait for a person's approval? (owner, 2026-12-19, agent channel poll 325, channel message 4324)
- Before: the stock quantity had moved to tier 3 (#16759: it comes as a card a person applies). Four fields stayed in tier 2, where an agent allowed reversible changes applies them at once: a contact's member link (`member_id`) and expiry date (`expiration_date`), a product's stock tracking (`track_stock`) and backorder setting (`backorder`).
- Offered: all four wait for approval; only the member link and the expiry date; as it is. Owner: "Dördü de onaya kalsın".
- So: the four fields are tier 3. Who has member access and whether a product keeps selling is a person's call. The other tier 2 fields do not change. No schema.

Related: docs/memory/workspace/agent-flows-hunt.md
