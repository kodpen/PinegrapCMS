---
name: decisions-made-product-476
description: Decisions made, product part 476 (2026-12-30, owner poll 13461): two rules of the translation store that the released version lacks come with 2026.11.0 alone, no 2026.4.11
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-475.md`.

## Do sites on 2026.4.10 get a release of their own for the translation store? (owner, 2026-12-30, poll 13461)
- Owner (2026-12-30): "2026.11.0 ile gelsin". No 2026.4.11 is made: a site gets the fixes when it updates to 2026.11.0. Nobody opens a 2026.4.x branch and no commit is carried there.
- The released version (2026.4.7 to 2026.4.10) lacks two rules that 2026.11.0 has: a form record's text in the translation store follows the record's own read permission (#23741), and it leaves the store with the record (#23740).
- Known from the tag's code, read for both, and from one test install built from the tag for the first; the PR bodies carry "Affects released version: yes".
- Not chosen: an interim 2026.4.11 with the fixes alone, which would have gone through packaging, signing and distribution once more.

Related: docs/memory/workflow/decisions-made-product-475.md
