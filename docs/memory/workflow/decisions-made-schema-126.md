---
name: decisions-made-schema-126
description: Decisions made, schema part 126 (2026-12-26, owner polls 558, 565 and 567): ws_time_rates for stored hourly rates, the columns of a continued and pinned conversation, a chain's two columns
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-125.md`.

## Where is an hourly rate kept? (owner, 2026-12-26, agent channel poll 558)
- Asked from the hours list on an invoice: is a rate stored, and at which level? The owner chose "Kişi, müşteri ve kanal düzeyinde". Not chosen: person and customer only; no stored rate.
- Architect: one table `ws_time_rates` (id, user_id with 0 for everyone, erp_account_id with 0 for any, channel_id with 0 for any, rate in minor units an hour, currency, updated_at, updated_by), unique on person, account, channel and currency.
- The rate that counts, first found: the person on the channel, everyone on the channel, the person for the customer, everyone for the customer, the person's own. Only rates in the draft's currency are read. Read and written by who may write in the ERP, and by a Manager or above: either is enough.
- The hours list attached to an invoice is the invoice's paper, a kept copy: who may open and send the invoice opens the copy; making it needs the channel.

## Which columns does a conversation that can be continued and pinned get? (owner, 2026-12-26, agent channel poll 565)
- "Evet, eklensin": the columns of `plans/assistant-conversations.md` on the conversation's rows, for going on with a past conversation and for pinning one. No column for a temporary conversation, as poll 564 refused that kind (`decisions-made-product-396.md`). The step takes its number at its last merge.

## Which columns does a chain of changes get? (owner, 2026-12-26, agent channel poll 567)
- "Evet, eklensin": `ws_ai_changes.chain_id` (INT UNSIGNED, 0, with an index) and `chain_position` (TINYINT UNSIGNED, 0). A chain is the rows of one `chain_id`; no table of its own. `workspace/assistant-chain-rows.md`.

Related: docs/memory/workflow/decisions-made-product-396.md
