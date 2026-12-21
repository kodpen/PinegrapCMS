---
name: decisions-made-product-270
description: Decisions made, product part 270 (2026-12-20): the daily digest is written by Pinegrap AI where nobody chose a writer; Claude stays a choice and a stored choice stays
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Who writes the daily digest where nobody chose? (owner, 2026-12-20, agent channel poll 334, message 4744)
- Before: Site Settings › Assistants and agents › Daily digest › "Written by" offers Claude and Pinegrap AI (`decisions-made-product-201.md`); a site where nobody chose reads Claude (`ws_digest_normalize()`, `ws_digest_seed()`).
- Owner (message 4740): "bu günün özeti için şu anda claude kullanılıyor pinegrap ai da yanıt verebilsin, veya direkt pinegrap ai olsun".
- Offered: the default becomes Pinegrap AI; as it is; Pinegrap AI takes over on a day Claude's digest does not come; only Pinegrap AI writes. Owner: "Varsayılan Pinegrap AI olsun".
- So: on a site where nobody chose a writer, the digest's writer is Pinegrap AI when it is ready. Claude stays a choice. A stored choice stays: a digest that is on and written by Claude is still written by Claude until an administrator changes "Written by".
- Not chosen: no fallback from Claude to Pinegrap AI on a day the digest does not come, and Claude is not taken out of the digest.

## What is the architect's, not his?
- Architect (2026-12-20): what counts as "nobody chose" and how it is read was step DW1 of the plan `digest-default-writer`; the rule as built is in `workspace/workspace-daily-digest-writer.md`.

## Is it built?
- Yes: step DW1 (`workspace/workspace-daily-digest-writer.md`).

Related: docs/memory/workflow/decisions-made-product-201.md, docs/memory/workspace/workspace-daily-digest-setting.md, docs/memory/workspace/workspace-daily-digest-writer.md
