---
name: claude-connector-listing
description: A connector listing in Claude's directory for a server whose address is each customer's own: Anthropic's pages (2026-11-17), the form (2026-12-08), the URL pattern, sign-in, what is asked of Anthropic
---

## Can the directory list a site's MCP server though every site has its own address?
- On paper, by the pages read on 2026-11-17 (`claude.com/docs/connectors/building/authentication`, "Servers with per-customer URLs"): the submission's Connection step offers "Universal URL", "Multiple URLs" (a fixed set, such as one for each region) and "URL pattern", an anchored regular expression every customer's URL must match. "Each user enters their own URL when they connect"; Claude lowercases the host before it checks.
- A listing that uses one "can be published only once it has the **Verified** label, and its review takes longer". Verified is not applied for: Anthropic scans a submission, lists it as Community, and may escalate a listing to Verified review, where reviewers try each tool.
- The documented example is a vendor's own subdomain (`^https://[a-z0-9-]+\.mcp\.example\.com/mcp$`); whether a pattern that takes any customer domain passes is not stated. Listings of self-hosted products show no fixed address in the directory (n8n, Metabase, YouTrack, Sourcegraph), and Metabase's manual tells its users to enter their own MCP URL there.

## How does Claude sign in under a pattern?
- With a client-ID metadata document when the authorization server states `client_id_metadata_document_supported: true` and `none` among `token_endpoint_auth_methods_supported`, otherwise by registering itself. Client credentials held by Anthropic are tied to exact URLs and cannot be used with a pattern.
- A site states both and takes both (`pg_oauth_metadata()` in `includes/oauth/server.php`, `api-oauth-server.md`).

## What works with no listing?
- An install link opens Claude's "Add custom connector" dialog filled in: `https://claude.ai/customize/connectors?modal=add-custom-connector&connectorName=NAME&connectorUrl=ENCODED_URL`.

## And the official MCP Registry?
- An entry's URL may hold variables, the whole host among them ("enables multi-tenant deployments"); publishing proves a namespace by a DNS record or a GitHub login. It "doesn't surface your server in Claude".

## What does the connector form show? (read 2026-12-08)
- Seven steps; only the first was read. It takes the server from a custom connector of the organization and asks how its URL is set: one URL for everyone, several URLs, a URL pattern, or a URL for each customer; then whether sign-in is required and how Claude is known to the server (registering itself, a client-ID metadata document, credentials Anthropic holds, credentials the organization gives).
- "URL pattern" is shown as open to partner servers only. A site's pattern would be `^https://[a-z0-9.-]+/mcp\.php$`.

## What is decided?
- Owner (2026-11-14): a plugin bundle (`workflow/decisions-made-product-51.md`). That stays.
- Architect (2026-11-17, agent channel message 7524): the "Connect to Claude" button built from the install link (done, CB4a); the MCP Registry entry joins the plan.
- Owner (2026-12-08, `workflow/decisions-made-product-189.md`): the site's server is submitted as a connector beside the skills-only plugin, once Anthropic answers.
- Architect (2026-12-10): the connector no longer waits for that answer; the form's own first step shows it (`plans/claude-site-skills.md`, `claude-connector-form.md`).
- The question is written for him and he sends it to `directory@anthropic.com` from his own mail: whether a non-partner may use a URL pattern, whether a pattern may take any customer domain, and how policy 3F reads an address the person types.

Related: docs/memory/api/claude-plugin-census.md, docs/memory/api/api-mcp-server.md, docs/memory/api/claude-org-automatic-connection.md
