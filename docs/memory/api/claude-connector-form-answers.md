---
name: claude-connector-form-answers
description: The answers proposed to the owner for the connector form of Claude's directory (2026-12-11), field by field with the fact each rests on, and what is open before he submits
---

## What is this?
- The proposal of step KS5 (plan `claude-site-skills`) for the form in `claude-connector-form-source.md` and `claude-connector-form-steps.md`. Nothing was typed into the form or submitted. The owner confirms each answer and submits himself.

## What is proposed for Source?
- The server: the organization's custom connector for `mcp.php` at the test site's root. "URL pattern" with `^https://[a-z0-9.-]+/mcp\.php$`; Test URL: that same address.
- "Always required": a call without credentials gets a 401 (`api-mcp-server.md`). "Client ID metadata document": a site states it and Claude came with its document in the trial (`claude-skills-trial.md`); the pages prefer it under a pattern. No headers.

## What is proposed for Listing?
- Name "Pinegrap CMS", short name `pinegrap-cms` (`claude-plugin-directory-validate.md`: `pinegrap` was refused on the plugin form as too close to a listed connector).
- Categories: Productivity, Commerce & Shopping, Communication. Documentation `https://pinegrap.com/claude`, support `https://pinegrap.com/contact`, privacy policy `https://pinegrap.com/claude-privacy`; no enterprise managed auth page (`claude-org-automatic-connection.md`).
- The one-liner and the description say: the person's own self-hosted site, its address typed by the person, rights ticked on the site's consent screen, a dry run before a write, nothing that moves money, no server of Kodpen in between, 2026.11.0 or newer.

## What is proposed for Test & launch?
- Use cases: a tour of the site ("What is on this site?") and following orders ("The three most recent orders and their status?"), both tried in the trial; the day in Workspace, not tried.
- Prerequisites: a site on 2026.11.0 or newer over https with `mcp.php` at its root, an active sign-in (OAuth) application under Application Access (`api-oauth-server.md`: without one every OAuth address answers 404), and an account on that site.
- "Read and write". The tested box is the owner's: every tool was called once through `mcp.php` on a sandbox, not through MCP Inspector or Claude (`claude-connector-tool-run.md`).

## What is proposed for Data handling?
- "The API is ours": the server is the product's own code calling the site's own API in-process, though it runs on the customer's hosting, which the additional notes say.
- Personal health data: "Other / depends on configuration", the owner's call: no health feature of the product was looked for, and a site holds whatever its owner collects with its forms.
- Sponsored content: "No": the server answers with the site's own records.

## Which acknowledgments stand on a fact?
- Money: `api-plugin-scopes.md`. Tool descriptions: `claude-connector-tool-run.md` and its test; #14917 and #14915 are closed.
- Conversation data: the server gets a tool call's arguments only; `api_request_log` keeps the application, request id, method, path, status, error code, IP address, duration and time, never a body.
- Documentation: the pages are live but still describe the plugin and name 2026.4.10; step KS8 rewrites them, and 2026.11.0 is not released yet (`release/release-status.md`).

## What is open before the owner submits?
- `claude-connector-form-open.md`: the partner note, the acknowledgment on AI-made media, the icon and the test account.

Related: docs/memory/api/claude-connector-form.md, docs/memory/api/claude-connector-form-steps.md, docs/memory/api/claude-connector-form-open.md, docs/memory/api/claude-skills-trial.md, docs/memory/api/claude-plugin-listing-pages.md
