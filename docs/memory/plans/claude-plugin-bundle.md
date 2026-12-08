---
name: claude-plugin-bundle
description: Plan (owner 2026-11-14): a Pinegrap plugin bundle for Claude's directory: a site's MCP server connected by its address, skills for common site work, the listing; its own repository
---

## What is asked?
- Owner (2026-11-14), on Anthropic's directory of plugins and connectors (`claude.com/docs/directory/publish`): "pinegrap için bir araç paylaşabiliyor muyuz claude içinde kullanıcılar hızlıca entegre olabilsin diye?", then, on the plugin bundle: "yapalım." Record: `workflow/decisions-made-product-51.md`.
- A bundle: the owner's choice. A listing by each user's own address and a hub server are not decided (`api/claude-connector-listing.md`).

## What is there today?
- Each site is an MCP server over Streamable HTTP: every API route its caller's scopes cover is a tool with a title, `readOnlyHint` and `destructiveHint` (`includes/mcp/tools.php`); OAuth with open registration that real clients pass (`api/api-oauth-client-compat.md`); resources and prompts (`api/mcp-resources-prompts.md`).
- Anthropic's rules for bundles and connectors, and our tools checked against them: `api/claude-plugin-census.md`, `api/claude-plugin-tool-check.md`.

## Which steps?
- Owner (2026-12-08, `workflow/decisions-made-product-188.md`): CB3 is written now, before the launch, as his test site runs the published beta. One worker has it; no coordinator gives it out again. The listing (CB4, CB4b) waits for the release, and CB5 comes after CB4.
- The steps CB1 to CB5 and what waits for the release of 2026.11.0: `claude-plugin-bundle-steps.md`. CB1 and CB2 are done; the "Connect to Claude" button (CB4a) goes now.

## What is asked of the owner along the way?
- The repository is `kodpen/pinegrap-claude-plugin`, opened private and empty by the architect on his word (2026-12-08, `workflow/decisions-made-product-188.md`); the name is his to change. CB3 commits the bundle there. He says when it turns public, before CB4.
- Before CB4: policy 3F (the developer controls every endpoint) against sites that are their owners'; the architect asks him with what CB3 reads on Anthropic's pages.
- Before CB4: he reads the privacy policy's text, confirms the icon, and has the filled test site reviewers sign in to. He submits from his own account; a session accepts no terms.
- The pages are on pinegrap.com, never in this repository: `/claude` (setup), `/claude-privacy`, `/contact` for support; written after CB3 (`api/claude-plugin-listing-pages.md`, with what the directory's form asks).

## What does every step keep?
- Nothing in the public repository tells of a session, a model or this repository's process (Fixed rules 2); no key, secret or customer data; English texts.
- The plugin can do only what the person's token allows: scopes as today, a dry run where a route has one, change cards where the site proposes instead of writing.
- No table or column; a step that needs one stops and asks the architect. CB1 first; CB2 and CB3 after it, side by side; CB4 after both.
- Claim as `[plan:claude-plugin-bundle] <step> — <topic>`.
