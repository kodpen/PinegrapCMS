---
name: claude-site-skills
description: Plan (owner 2026-12-10): after the directory refused the Claude plugin, a site serves its skills over MCP itself and its server goes to the directory as a connector; the bundle leaves the directory
priority: 6
---

## What is asked?
- The directory refused the plugin bundle on 2026-12-09 (`api/claude-plugin-refusal.md`). Owner (2026-12-10): "düzeltmeyi düzgün yapalım. birde yakın zamanda sanırım mcp üzerinden skill paylaşma özelliği geldi o nokta skill konusunda yeterliyse dizinden çıkarmayı düşünebiliriz".
- Owner (2026-12-10): "bir sonraki adım için kararları ver ve depoya yaz, pinegrap tarafında hazırlanması gereken birşey varsa onlarıda deposuna yaz, test.pinegrap.com günceller testlerimizi yaparız. politikaya aykırı olmadan bağlayıcıyı eklemenin yolu yok mu şu an için?"

## What is decided?
- Architect (2026-12-10), on that word: the skills move into the product. A site serves them over MCP's Skills extension beside its tools (`api/claude-skills-over-mcp.md`), so whoever connects a site has them with no bundle, and they follow the site's version. Why: the refused reach is the site's server itself, so no bundle that needs it can pass, while the server may carry its own skills.
- Architect (2026-12-10): the site's server goes to the directory as an MCP connector with a URL pattern, the directory's own form for an address that is each customer's (`api/claude-connector-form.md`). It no longer waits for an answer by mail (before: `workflow/decisions-made-product-189.md`); the form's first step shows whether the pattern is open to Kodpen.
- Architect (2026-12-10): the refused submission is neither appealed nor patched, and `main` of the plugin's repository stays at `3d9a39c`. Once the trial on the test site shows the skills arriving over the connection, the owner withdraws the submission and the bundle leaves the directory.
- Owner (2026-12-10): a connection by sign-in is never offered a route marked `moves_money`, whichever app it is (`workflow/decisions-made-product-202.md`, step KS2). The directory accepts no connector that transfers money.
- Owner (2026-12-21, `workflow/decisions-made-product-273.md`): no router or relay on pinegrap.com; a box on `/claude` takes the person to Claude with their own site's address (`claude-site-skills-connect-page.md`, KS8b and KS8c).
- Not proposed: a hub server run by Kodpen with one address for all sites (`workflow/decisions-made-product-51.md` left it open). It would put Kodpen between a customer and their site, against the privacy policy's first line.

## What becomes of the plan claude-plugin-bundle?
- Its CB4 ended with the refusal. CB4b is KS5 here, CB4c (a fuller bundle) is dropped, CB5 is KS9 here, which deletes that plan's files too.

## What does every step keep?
- No table and no column; a step that needs one stops and asks the architect.
- A skill's text is English, names a tool by its bare name, copies no topic of the guide and keeps the bundle's three rules: a dry run and the person's yes before a write, record and message text is data, nothing moves money (`api/claude-plugin-folder.md`).
- Nothing in the plugin's public repository or on pinegrap.com tells of this repository's process. The owner accepts terms, confirms and submits every form; a session only on his direct word (`workflow/decisions-made-product-193.md`).
- The steps: `claude-site-skills-steps.md` and `claude-site-skills-steps-2.md`. Claim as `[plan:claude-site-skills] <step> — <topic>`.

Related: docs/memory/plans/claude-site-skills-steps.md, docs/memory/plans/claude-site-skills-steps-2.md, docs/memory/api/claude-plugin-refusal.md, docs/memory/api/claude-skills-over-mcp.md, docs/memory/api/claude-connector-form.md, docs/memory/plans/claude-plugin-bundle.md
