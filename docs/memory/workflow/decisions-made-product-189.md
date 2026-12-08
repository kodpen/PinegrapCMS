---
name: decisions-made-product-189
description: Decisions made, product part 189 (2026-12-08): the Claude plugin is first submitted as skills only, the site's server as a connector beside it; the plan stays open for a second, fuller submission
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-188.md`.

## What is submitted to Claude's directory first? (owner, 2026-12-08, said to the architect)
- Before: the bundle carried the MCP server reference with the person's site address as a `userConfig` value (CB3), and policy 3F was his to answer before the listing.
- Read on the day: 3F asks that the developer controls every endpoint a bundle declares, and a site is its owner's. The connector form shows "URL pattern" as open to partner servers only.
- Owner (2026-12-08): "şöyle yapalım beceriler ve bağlayıcı olarak göndeririz planı tamamen kapatmayız, onaylandıktan bir süre sonra birde geliştirerek tekrar şansımızı deneriz o zaman 3f sorunu ile uğraşırız … o zamana en uygun şekilde ön paket olur bu".
- Decided: the first submission is the bundle with skills and commands only, no server; each person adds their site as a custom connector. The site's server is submitted as a connector beside it, once Anthropic answers on the URL pattern.
- The plan stays open: some time after the approval a second, fuller version is submitted, and 3F is taken up then.
- In the plugin's repository `main` is the skills-only version; the version with the server reference is kept on the branch `site-connection`. Owner (2026-12-08): "Evet, değiştir".

## What else did he decide on the way to the form?
- The icon is the mascot. Owner (2026-12-08): "maskot olsun".
- The reviewers sign in to the test site with its `admin` account, under a fresh password he sets, given only through the submission form. Owner (2026-12-08): "admin kalsın".
- The privacy policy: he approved the text ("Evet, uygun"), the pages went live on his word ("Evet, yayınla"), and the line on taking the access back in Claude became "disconnect or remove the connector" ("Evet, düzelt"), as removing a skills-only plugin ends no connection.
- The question to Anthropic (a URL pattern for a non-partner, a pattern that takes any domain, 3F and an address the person types) is written for him; he sends it to `directory@anthropic.com` from his own mail.
- The repository is public: asked in the agent channel (message 1186), Owner (2026-12-08): "Evet, aç". Before: private until his word (`decisions-made-product-188.md`).
- Unchanged: he answers, confirms and submits from his own account (`decisions-made-product-69.md`).
- For running sites: nothing changes; the bundle is outside the product.

Related: docs/memory/plans/claude-plugin-bundle.md, docs/memory/plans/claude-plugin-bundle-steps.md, docs/memory/api/claude-plugin-directory-form.md, docs/memory/api/claude-connector-listing.md
