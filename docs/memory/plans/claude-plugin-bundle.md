---
name: claude-plugin-bundle
description: Plan (owner 2026-11-14): a Pinegrap plugin bundle for Claude's directory, in its own repository: first submitted as skills only with the site's server as a connector, a fuller version later
---

## What is asked?
- Owner (2026-11-14), on Anthropic's directory of plugins and connectors (`claude.com/docs/directory/publish`): "pinegrap için bir araç paylaşabiliyor muyuz claude içinde kullanıcılar hızlıca entegre olabilsin diye?", then, on the plugin bundle: "yapalım." Record: `workflow/decisions-made-product-51.md`.
- A bundle: the owner's choice. A listing by each user's own address and a hub server are not decided (`api/claude-connector-listing.md`).

## What is there today?
- Each site is an MCP server over Streamable HTTP: every API route its caller's scopes cover is a tool with a title, `readOnlyHint` and `destructiveHint` (`includes/mcp/tools.php`); OAuth with open registration that real clients pass (`api/api-oauth-client-compat.md`); resources and prompts (`api/mcp-resources-prompts.md`).
- Anthropic's rules for bundles and connectors, and our tools checked against them: `api/claude-plugin-census.md`, `api/claude-plugin-tool-check.md`.

## Which steps?
- The steps and their state: `claude-plugin-bundle-steps.md`. CB1, CB2, CB3 and CB4a are done.
- Owner (2026-12-08, `workflow/decisions-made-product-189.md`): the first submission is the bundle with skills and commands only, no server; the site's server is submitted as a connector beside it once Anthropic answers on the URL pattern.
- The plan stays open: some time after the approval a second, fuller version is submitted, and policy 3F (the developer controls every endpoint, against sites that are their owners') is taken up then. CB5 closes the plan after that.

## What is asked of the owner along the way?
- The repository `kodpen/pinegrap-claude-plugin` is public since 2026-12-08 on his word. The plugin is named `pinegrap-cms`, "Pinegrap CMS" (`workflow/decisions-made-product-190.md`), and the form's check passes.
- Done on 2026-12-08: he read and approved the privacy policy, chose the icon, had the pages published, the test site filled and the repository opened (`api/claude-plugin-listing-pages.md`, `api/claude-plugin-test-site.md`).
- Submitted on 2026-12-08 by the architect on his direct word (`api/claude-plugin-submission.md`, `workflow/decisions-made-product-193.md`); otherwise a session accepts no terms and submits nothing.
- His: the question to Anthropic on a connector whose address is each customer's own, sent from his mail (`api/claude-connector-listing.md`).
- The pages are on pinegrap.com, never in this repository: `/claude` (setup), `/claude-privacy`, `/contact` for support.

## What does every step keep?
- Nothing in the public repository tells of a session, a model or this repository's process (Fixed rules 2); no key, secret or customer data; English texts.
- The plugin can do only what the person's token allows: scopes as today, a dry run where a route has one, change cards where the site proposes instead of writing.
- No table or column; a step that needs one stops and asks the architect. CB1 first; CB2 and CB3 after it, side by side; CB4 after both.
- Claim as `[plan:claude-plugin-bundle] <step> — <topic>`.
