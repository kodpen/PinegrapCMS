---
name: version-cut-language-packs
description: A version, beta or final, is cut only when every offered panel language has no missing text: the count before the cut, who tops a pack up and when, why a top-up needs no quiet hour
---

## What is checked before a version is cut?
- For every panel language the catalogue offers besides Turkish and English: `php tools/lang_pack.php <code> --count` shows nothing missing. German, Spanish and French are offered since 2026.11.0.
- The merging session runs the count as part of cutting a version, beta or final, and does not cut while a pack lacks a text.
- Architect (2026-12-25), a working rule of the sessions, not an owner decision. Why: a key a later PR adds shows English in such a panel until a top-up, and on 2026-12-25 the three packs lacked 3,938 (de), 3,301 (es) and 3,410 (fr) of 92,487 texts.

## Who tops a pack up, and when?
- A worker's PR keeps adding Turkish alone (`tools/tr_add.php`); that rule did not change.
- A coordinator gives out one PR a language, language files only, by the method of `core/lang-pack-translating.md`, whenever the count has grown, and a last small one on the owner's word that a version is near. The owner names the day of a release himself and gives no notice, so a top-up is never kept for that hour.
- The sample texts of design templates are translated with the rest unless the pack's own memory file gives a reason to leave them.

## Does a top-up collide with the PRs that write the same shards?
- No quiet hour is needed: a shard two PRs wrote is settled by key, not by line, with `php tools/tr_resolve.php` (`--development=ours` in a train). Its path pattern takes every language folder under `includes/local/`, not Turkish alone (`core/lang-files.md`).

Related: docs/memory/core/lang-pack-translating.md, docs/memory/core/lang-files.md, docs/memory/core/software-languages.md
