---
name: decisions-made-product-191
description: Decisions made, product part 191 (2026-12-08): proposals of a job handed to the assistant that is also the second pair of eyes wait for a person, never applied by themselves
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-190.md`.

## Who looks at the proposals once the second assistant did the job itself? (owner, 2026-12-08, agent channel message 1195)
- The case (issue #14442): on a "Complete with an assistant" box, "If it does not answer" and "Second pair of eyes" name the same assistant. After the hand-over that assistant does the job, the box's settings dropped it as the second, and its proposals were applied with no review.
- Asked with three ways: a person decides, the first assistant reviews, or the box's settings are refused.
- Owner (2026-12-08): "Bir kişi karar versin".
- Decided: when a job passed by "If it does not answer" and the assistant doing it is the box's "Second pair of eyes", nothing of that job is applied at once, and "When the time ends: Apply" does not apply it either. The proposals wait for a person, and the card's row says why.
- Naming the same assistant in both settings stays allowed: no settings are refused, saved boxes are not touched. Without a hand-over the second assistant reviews the first one's work as before.
- When the fallback and the second pair of eyes are different assistants nothing changes.
- The architect's part (2026-12-08): such a row is not "Kept aside", as nobody found it unsuitable; a person's approval, one by one or by Approve all, applies it. No schema change: the job's `config.passed` and the box's saved `second` are enough.
- For running sites: the box is new in 2026.11.0, so no released behaviour changes.

Related: docs/memory/workspace/workspace-flows-assist-second.md, docs/memory/workspace/workspace-flows-assist-fallback.md
