---
name: claude-skills-trial
description: Trial of the skills a site serves over MCP on the test site (2026-12-11): Claude's chat listed and loaded them from a custom connector; a Code tab session did not get the connector; what is left
---

## What did the trial of 2026-12-11 show?
- Claude's chat lists and loads a site's skills from a custom connector, and their tool calls answer. Seen on claude.ai in a browser, with a member's account of a Team organization, against a build of `development` (`mcp-skills.md`).
- Claude Code: not seen. A Code tab session started after the connection did not get the connector at all. Step KS4 of plan `claude-site-skills` is open for that half only.

## How was the connector connected?
- On claude.ai the address `/settings/connectors` leads to the list `/plugins/yours` (filters All, Connectors, Skills). Connect on the organization's connector for `mcp.php` at the site root opened the site's "Connect Claude" screen: identified by claude.ai, the site account signed in, the answer going to claude.ai.
- Claude asked for all 38 scopes with client id `https://claude.ai/oauth/mcp-oauth-client-metadata` and redirect `https://claude.ai/api/mcp/auth_callback`.
- Ticked by default: the 23 "Read only" rights and "Workspace · Read and write". Not ticked: the 14 other write rights (Products, Inventory, Store settings, Pages, Bookings, Comments, Offers, Files, Calendars, Forms, Campaigns, Contact Groups, Send e-mail, Translations).
- Allow returned to claude.ai, which showed the connector as connected with 375 tools: 256 read-only, 119 write or delete.

## What did Claude's chat do?
- The composer's + menu, Plugins, listed eight skills as `<skill> · <connector name>`: form-records, my-day, orders, pages, products, site-tour, workspace-channels, workspace-mail. `blog-post` was not there: it needs a Forms write the default rights leave out (`mcp-skills.md`, "Who sees which skill?").
- The Skills filter of `/plugins/yours` and the connector's own page do not show them.
- "What is on this site?": the chat showed a line that skill `site-tour` of the connector was loaded (read in the Turkish interface), then read site information, the guide's `start`, three lists and the menus. All answered.
- "The three most recent orders and their status?": skill `orders` loaded, the guide's `store` read, the orders listed newest first. Answered.
- Nothing was written on the site. No fault of the site was met.
- The "Skills over MCP" switch under Organization settings > Connectors was not opened: the account is a member, not an Owner. The skills loaded all the same.

## What did Claude Code do?
- A Code tab session (2.1.335) started minutes after the connection, same account: no row for the connector among its connectors, no tool of it, no `claude_ai_…` skill. Its list held only Anthropic's own connectors; the organization's custom connector was not offered to it. Why is not known: the Code tab's own + menu was not looked at.
- On the command line Claude Code was signed in with another member's account, so it showed the connector as "Needs authentication": a connector's sign-in is per person (`claude-code-mcp-sign-in.md`).

## What is left?
- Claude Code alone: the owner turns the connector on in a Code tab session's + menu if it is offered there, or signs it in on the command line; then a new interactive session shows whether `claude_ai_<connector>:<skill>` are listed and one loads.
- The connection this trial made stands on the test site's Connected applications screen until the account's password changes (`claude-plugin-test-site.md`).

Related: docs/memory/api/claude-skills-over-mcp.md, docs/memory/api/mcp-skills.md, docs/memory/api/claude-plugin-test-site.md, docs/memory/api/claude-code-mcp-sign-in.md
