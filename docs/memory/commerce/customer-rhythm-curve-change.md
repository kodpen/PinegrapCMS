---
name: customer-rhythm-curve-change
description: A stage the store's curve alone changed (architect, 2026-12-18, #16219): the stored stage follows the same night with no event, stage_at kept; why no event, what that leaves out
---

## What does the nightly pass do when only the curve changed a customer's stage?
- Architect (2026-12-18, agent channel message 3480, issue #16219): the stored stage follows the curve the same night and nothing is told. `moved` stays false; `stage_before` and `stage_at` keep the last move that was told.
- No wait of a night and nothing new stored: neither the curve's day nor a held stage is kept.

## What was wrong before?
- Rule H7 in `pg_customer_rhythm_pass_row()`: between orders, when yesterday's stage worked out under today's curve equalled today's, the pass put the old stage back. It did so every night after, so a customer held in "Slipping away" by a curve change never reached "Lost".
- The report, the contact card and the group rule "Rhythm stage is Lost" read the stored stage and never saw those customers.

## Why is no event told?
- `commerce/customer-rhythm-events.md`: a curve-only change is no move; a first fill and a rebuild tell nothing. The fault was the stored stage not following the curve, not the missing event.
- Known result: a customer who becomes "Lost" by a curve change gets no `customer.rhythm_stage_changed`, so a flow that starts on Lost does not start for them; the group rule reaches them. Telling the event later would change the product's behaviour: the owner's to decide.

## What stays?
- A stage moves only forward between orders.
- A customer whose last order was refunded or cancelled moves for real, with the event.

Related: docs/memory/commerce/customer-rhythm-store.md, docs/memory/commerce/customer-rhythm-events.md
