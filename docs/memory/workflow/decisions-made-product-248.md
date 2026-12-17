---
name: decisions-made-product-248
description: Decisions made, product part 248 (2026-12-17): Claude's connector form refused the any-domain URL pattern; the form is left, Anthropic is asked, sites connect as custom connectors
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-247.md`.

## What did the form do with the pattern? (seen 2026-12-17)
- The owner filled in the step Source himself: the organization's custom connector for `mcp.php` at the test site's root, "URL pattern" `^https://[a-z0-9.-]+/mcp\.php$`, the same address as Test URL. The form detected the sign-in and its probes passed.
- On Next it refused the pattern (read in the Turkish interface): only the subdomain may vary, and the host name must end with the submitter's own domain with no variable part, for example `^https://[a-z0-9-]+\.mcp\.example\.com/mcp$`.
- So a site on a customer's own domain cannot be listed with a URL pattern. The refusal is a rule on the pattern's shape; it does not name partners, and whether a partner is treated otherwise is not known.

## What follows? (owner, 2026-12-17)
- Owner: asked "Form her alan adını kabul eden deseni reddetti. Nasıl devam edelim?", he chose "Formu bırak, Anthropic'e sor".
- So: the connector form is not submitted. The owner writes to `mcp-review@anthropic.com`: is there a way to list a self-hosted product whose users type the address of their own server on their own domain, what it asks of the publisher, and if there is none, whether a custom connector is the expected way.
- Until an answer a site connects as a custom connector, and its skills come over that connection (`api/claude-skills-trial.md`). Nothing in the product waits for the directory.
- Not chosen: "Yalnızca pinegrap.site listelensin" (a pattern ending in the hosting domain, so only sites Kodpen hosts), "Dizinden vazgeç".
- Architect (2026-12-17): the same any-domain address is not tried through "Customer-specific URL"; the form states its rule, and another field is no way round it.
- Unchanged: the plugin's submission is withdrawn by the owner and its repository and the pinegrap.com pages follow (`plans/claude-site-skills-steps-2.md`, KS6 to KS8); the pages describe the custom connector.

Related: docs/memory/workflow/decisions-made-product-247.md, docs/memory/api/claude-connector-form.md, docs/memory/plans/claude-site-skills-steps-2.md
