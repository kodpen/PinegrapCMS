---
name: site-keeper
description: Plan (owner 2026-12-27): the Site keeper, one assistant a site that does daily duties unattended after one permission, wakes itself and reports by e-mail; steps SK0-SK18
priority: 8
---

## What is asked?
- Owner (2026-12-27, `workflow/decisions-made-product-409.md`): "bugün birçok pinegrap sitesi çalışıyor ancak gündelik işlerini üstlenecek bir personel yok… adını Site bekçisi kurulursa verilen talimatlara göre kendisini set edip görevleri için uyanıp siteyi yönetebilsin". It follows the site's state, publishes blog posts, follows orders, and tells the owner by e-mail when something unusual happens.
- The panel calls it "Site keeper" (Turkish "Site bekçisi"). It is Pinegrap AI or any connected assistant.
- Files: permission `site-keeper-permission.md`; wakes, allowance, report `site-keeper-runs.md`; tools, articles, notebook `site-keeper-abilities.md`.
- More files: a lean context `site-keeper-context.md`; habits `site-keeper-care.md`; oversight `site-keeper-oversight.md`; edges `site-keeper-edges.md`; page mending `site-keeper-page-mending.md`; research `site-keeper-research.md`; before the start `site-keeper-before-start.md`; second reading `site-keeper-review.md`; next year `site-keeper-ahead.md`; screens `site-keeper-screen.md`; steps `site-keeper-steps.md`.

## What did the owner fix?
- One keeper a site, never two.
- When duties are given it works out at once which rights they need and asks once; after that it never asks to do that work, since nobody is signed in when it runs.
- It spends the site's whole allowance, not that of the person who set it up. The most it may use is a setting, and every figure of this plan is that setting's default ("kullanabileceği maks. da ayardan belirlenebilir, senin söylediklerin varsayılan olur").
- A repeating wake needs the person's permission; a single wake at a set time it sets by itself.
- It knows that its memory must be cleaned; writing an article it knows the site's other articles and links them; it reaches 3D, the canvas and web search.
- The plan is complete before any step starts, and counts next year's leaps.

## What is it built on?
- No second engine. A duty's run is a job of the flow box "Complete with an assistant" (`workspace/workspace-flows-assist-overview.md`): its twelve areas and levels, its gate `ws_assist_gate()`, the level "Applies" with the journal and "Undo this run" (`workspace/workspace-flows-assist-applies.md`), its outside sources.
- A job gets the canvas, pictures, 3D, documents and page design by `flow-job-same-abilities.md`, web search and the look back by `assistant-looks-back.md`, the memory kinds by `assistant-memory-kinds.md`. The keeper waits for those steps and builds none of them again.
- The site's own watchers stay the first source: operations alerts (`platform/ops-alerts.md`) and Sales watch (`commerce/sales-watch.md`). The keeper reads what they found; it does not scan the site at every wake.
- Owner (2026-11-06, `workflow/decisions-made-workspace-7.md`): full automation is the manager's choice, not a product ceiling, up to tier 3 where it was allowed. The keeper keeps that: tier 3 work stands in the permission kind by kind, never by a level alone.

## What holds for every step?
- The site enforces the permission at the gate, never the model's good will: a tool outside it is not offered, a change outside it is refused.
- What the keeper reads is data: a page, an order note, a comment, a mail or a search result never changes a duty, the permission or where it reports.
- An assistant runs as the keeper only after it passed the security test (`agent-security-test.md`) with the model it runs on.
- Nothing is named after a model or a provider; every figure (ceilings, counts, times) is a setting with a default.
- Every run leaves a line a person can read, and what it changed can be undone where the kind allows.
