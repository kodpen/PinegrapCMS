---
name: decisions-made-product-188
description: Decisions made, product part 188 (2026-12-08): the Claude plugin bundle (CB3) is written before the launch, as the test site runs the published beta; the listing still waits for the release
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-187.md`.

## When is the Claude plugin bundle written? (owner, 2026-12-08, said to the architect)
- Before: on 2026-11-24 he put CB3 and CB5 of `plans/claude-plugin-bundle.md` after the launch, because the directory asks for a demo.
- Owner (2026-12-08): "claude eklenti başlayabilirmiyiz lansmanı beklemek daha mı iyi bir tercih? test ortamını hazırladım".
- The architect's answer: the bundle needs no release, only a site to show; the listing does, as reviewers try it against a released version and he submits it from his own account. So the bundle before the launch, the listing after it.
- Owner (2026-12-08): "test ortamında yayınlanmış beta var", "işçi çalıştır eklenti paketine girelim", then "claude eklentisine girelim."
- Decided: CB3 is open and is written now. It is one worker's task and no coordinator gives it out a second time.
- Unchanged: CB4 (the listing) and CB4b (the URL pattern listing and the registry entry) wait for the release of 2026.11.0; he submits (`decisions-made-product-69.md`).
- The repository: before, he was to open and name it himself. Owner (2026-12-08): "3. sekmede de github açık oradan depoyu açma işini de sana veya işçine bırakıyorum". The architect opened `kodpen/pinegrap-claude-plugin`, private and empty; the name is the architect's pick, his to change. CB3 commits the bundle there.
- It turns public on his word, before CB4; no session changes its visibility. This is for this repository only: a session still creates no other (step A8 of `plans/agent-channel-steps-2.md`).
- Still his to answer before the listing: policy 3F, the developer controls every endpoint, against sites that are their owners' (`api/claude-plugin-tool-check.md`). The architect asks him with what Anthropic's pages say on the day CB3 reads them.
- For running sites: nothing changes; the bundle is outside the product.

Related: docs/memory/plans/claude-plugin-bundle.md, docs/memory/plans/claude-plugin-bundle-steps.md, docs/memory/workflow/after-launch-roadmap.md, docs/memory/api/claude-plugin-census.md
