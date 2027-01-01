---
name: decisions-made-product-501
description: Decisions made, product part 501 (2027-01-01): an import's record of which author is which account is kept as long as the account stands, so a later import's articles have their owner
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-500.md`.

## Is the record of which author is which account kept after 30 days? (owner, 2027-01-01, poll 711, message 14670)
- Asked: an import opens accounts for the authors and binds their articles to them. The record that says which author is which account was deleted after 30 days by the rule on keeping personal data, so articles imported later came in without an owner. It holds the old site's name and the author's sign-in name, no e-mail. Should it be kept for authors whose account still stands and was not erased?
- Owner (2027-01-01): kept ("Saklansın").
- Why: an author's newer articles stood without an owner beside older ones that had one (#24216). It replaces "leave it for now", the first answer to that issue.
- Architect (2027-01-01, message 14672): the record goes with the account, at its deletion and at an erasure, and the clean-up takes one whose account is gone. Contacts, products and redirects go at 30 days as before. An account is never matched by its e-mail address. No schema change.
- Running sites: the content import comes with 2026.11.0, so nothing changes for them.

Related: docs/memory/platform/import-author-row-kept.md, docs/memory/core/erasure-imports.md
