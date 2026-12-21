---
name: claude-connect-page
description: What the "Find my site" box on pinegrap.com/claude reads from a site: the oauth-protected-resource address, resource, resource_name, open origin header, 404; from 2026.4.10
---

## What does the page ask a site?
- `GET <address>/.well-known/oauth-protected-resource<folder>/mcp.php`, from the page's own script, no credentials, 8 second limit. The address is what `pg_oauth_resource_metadata_url()` builds for the site's MCP address (`pg_oauth_resource_addresses()['mcp'][0]`).
- Site at the root: `https://example.com/.well-known/oauth-protected-resource/mcp.php`.
- Site in a folder: the folder comes twice, `https://example.com/shop/.well-known/oauth-protected-resource/shop/mcp.php`.
- The site's router hands the name to `oauth.php` (`pinegrap/router.php`, the `.well-known/` pattern), so the request needs the router, as every page does.

## What does a site with sign-in on answer?
- 200, JSON from `pg_oauth_resource_metadata()`: `resource` is the MCP address on the configured host (`https://example.com/mcp.php`, `https://example.com/shop/mcp.php`), never the request's Host header; `resource_name` is the organization's name and " MCP" (the host when the name is empty). Also `authorization_servers`, `scopes_supported`, `bearer_methods_supported`.
- The page takes a fitting answer as: `resource` an https address ending in `/mcp.php` on the host that answered. It shows `resource_name` without " MCP".
- The "Connect to Claude" link the page builds is the one `pg_oauth_claude_connect_link()` builds (`claude-connect-button.md`); the panel's button uses the software folder's address (`['mcp'][1]`), which works on every server.

## Can a script on another origin read it?
- Yes. `pg_oauth_send()` sends `Access-Control-Allow-Origin: *` on every answer, the refusals included, and `pg_oauth_preflight()` answers an OPTIONS with it. The answer is `no-store`.
- Tried on a sandbox (2026-12-21): a page on `127.0.0.1:9100` fetched the site on `127.0.0.1:8000` in Chromium with `credentials: 'omit'`; 200 and the document read, and with the sign-in application disabled 404 `{"error":"not_found"}` read too.
- The page's own site must let the request out: pinegrap.com's `connect-src` is KS8c's question, not the customer site's.

## What does a site with sign-in off answer?
- 404 `{"error":"not_found"}` with the open origin header (`pg_oauth_gate()`): no OAuth schema, the API switched off in Site Settings, or no active sign-in application. With "Require https" on and a plain http request: 403.
- A site that is no Pinegrap site, or a version before 2026.4.10, answers whatever its server answers, usually a 404 page with no origin header, which the script cannot read: the page treats a failed fetch as "no Pinegrap site with sign-in answers here".

## From which version does a site answer this way?
- 2026.4.10, the first release with the OAuth server (read on `main`, 2026-12-21; 2026.4.9 has no `includes/oauth/`). The address, `resource`, `resource_name` (" MCP"), the header and the 404 are the same as on `development`.
- The open version adds the compact list's addresses (`mcp_compact.php`, `resource_name` " MCP (compact)"); the page never asks those.

## What pins it?
- `tests/claude_connect_page_test.php`: the address for a root and a folder site, the router taking it, `resource`, `resource_name`, the connect link, the open origin header in both answering functions, the 404 with no database. A change that breaks one breaks the page on pinegrap.com.

Related: docs/memory/api/claude-connect-button.md, docs/memory/plans/claude-site-skills-connect-page.md, docs/memory/workflow/decisions-made-product-273.md
