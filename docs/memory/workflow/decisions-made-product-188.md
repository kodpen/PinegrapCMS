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
- Unchanged: he opens the plugin's public repository and names it; until then the bundle is a folder of its own with no remote. No session creates the repository.
- Still his to answer before the listing: policy 3F, the developer controls every endpoint, against sites that are their owners' (`api/claude-plugin-tool-check.md`). The architect asks him with what Anthropic's pages say on the day CB3 reads them.
- For running sites: nothing changes; the bundle is outside the product.

Related: docs/memory/plans/claude-plugin-bundle.md, docs/memory/plans/claude-plugin-bundle-steps.md, docs/memory/workflow/after-launch-roadmap.md, docs/memory/api/claude-plugin-census.md
