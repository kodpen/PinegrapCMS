---
name: application-access-assistant-apps
description: Steps per assistant app in the MCP with sign-in guide (ChatGPT, Claude, Gemini, Grok, Mistral Vibe, Perplexity): who can add the site, the help page read, why Copilot is absent
---

## Where are the assistant apps' steps?
- Application Access, the MCP with sign-in guide, "Steps for each application": rows of `api_app_mcp_clients()` (`includes/api/app_guides.php`), drawn by `api_app_guide_body_html()` on the Connect tab and in step 3 of New application.
- A row is data, no code for one brand: `name`, `who` (who can add it), `steps` (a list), `snippet`, `help` (the app's own help page). An app whose page was not read has '' for `who` and `help`.
- Order: the assistant apps by name, then the developer tools by name, "Other applications" last. A new app takes its place by that rule.

## Which page was read, and what did it say? (read 2026-12-26, not tried with a real account)
- ChatGPT, help.openai.com 12584461: Business, Enterprise and Edu, on the web only; the page names no personal plan. No developer mode any more: Plugins, plus button, Add custom MCP server.
- Claude, support.claude.com 11175166: every plan, one custom connector on Free; on Team and Enterprise an owner adds it first. It reaches port 443 alone.
- Gemini app, support.google.com/gemini 17209137: 18 or over, in the US, a personal Google Account, English, History on; added in the web app.
- Grok, docs.x.ai/grok/connectors and connector-management: every Grok user; on Business and Enterprise a team admin adds it first.
- Mistral, docs.mistral.ai/le-chat MCP connectors: the app is now called Vibe; administrators only, the account's owner on Free, Pro and Max. The connector's name takes no space or special character.
- Perplexity, help center 13915507: names no plan; inside an organization an administrator opens "Allow members to add custom connectors", which is off at first.

## Why is Microsoft 365 Copilot not there?
- Its page (learn.microsoft.com, set-up-custom-federated-connectors, 2026-10-19) asks the administrator for a client ID and a client secret from the site. The site gives a client its ID only when the application registers itself (`api-oauth-client-compat.md`); no panel screen makes one by hand. A guide would end at that field.

## What must a changed guide keep?
- The app's own menu names stay as the app writes them, in every language. What its page does not say is not written.
- Read the page again before a row changes: ChatGPT dropped its developer mode step and Mistral renamed the app within one version of this guide.

Related: docs/memory/api/application-access-drawer-guides.md, docs/memory/api/api-oauth-client-compat.md, docs/memory/api/claude-connect-button.md
