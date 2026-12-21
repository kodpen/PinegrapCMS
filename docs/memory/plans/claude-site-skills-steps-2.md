---
name: claude-site-skills-steps-2
description: Plan claude-site-skills, steps KS5 to KS9: the connector form with a URL pattern, the bundle leaves the directory, the repository and pages after it, the connect page, the close-out
---

## In which order do they run?
- As `claude-site-skills-steps.md` says: the plan's holder marks lines `free`, and a line without the word waits.

## Which steps are there?
- KS5 (S, the owner's listing) The connector form. First its Connection step alone: is "URL pattern" offered to Kodpen? The pattern is `^https://[a-z0-9.-]+/mcp\.php$`, the test site the server the tools sync from, the name "Pinegrap CMS", 2026.11.0 named as what a site needs. If the pattern is not offered, the question goes to `mcp-review@anthropic.com` from the owner's mail and the step waits.
  - Looked at on 2026-12-11 (#15012, `api/claude-connector-form.md`): the pattern can be chosen, with a note that it is supported for partner servers only. Tried on 2026-12-17: the form refuses a pattern that takes any domain, the host must end with the submitter's own domain. Owner (2026-12-17): the form is left and `mcp-review@anthropic.com` is asked; this step waits for the answer, KS6 to KS8 do not (`workflow/decisions-made-product-248.md`).
  - The listing's texts and the answers of Use cases, Data handling and Compliance are proposed to the owner in Turkish beside the English; he confirms and submits.
  - An MCP Registry entry waits for the release of 2026.11.0, as before.
- KS5b (S, `free`) The voice message tool leaves a connection by sign-in (owner 2026-12-11, `workflow/decisions-made-product-210.md`): a second route mark beside `'moves_money'` on `workspace.messages.voice`, read where `pg_mcp_route_moves_money()` is, on `mcp.php` and the compact address alike; called by name it is refused with its own code and a sentence saying a person does it in the Workspace.
  - `tests/api_plugin_scopes_test.php` pins the marked list; `api/api-plugin-scopes.md` and `api/claude-connector-form-open.md` say it.

- KS6 (S, the owner's listing) The bundle leaves the directory: once KS4 shows the skills arriving, the owner presses "Withdraw submission". If KS4 shows Claude's chat loading no skill from a custom connector, this step waits for KS5's listing and the architect decides again.
- KS7 (S) The plugin's repository after KS6: the README says the skills come with the site and from which version; `documentationUrl`, `supportUrl`, `privacyPolicyUrl` and `icon` leave `plugin.json` (`api/claude-plugin-refusal.md`); the bundle stays installable by hand for apps that load no skill over MCP.
- KS8 (S, the owner's pages) pinegrap.com: `/claude` says the skills come with the connection and from which version, and its note on the directory goes; `/claude-privacy` speaks of the connection, and the owner reads its changed claims first (`api/claude-plugin-listing-pages.md`).
- KS8b (S, `free`) The answer the connect page reads, pinned by a test and tried from another origin: `claude-site-skills-connect-page.md`.
- KS8c (S, the owner's pages) The address box on `/claude` that takes a person to Claude with their own site's address, after KS8b: the same file.
- KS9 (S) Close-out: the lasting rules into `api/`, `api/claude-plugin-overview.md` rewritten for skills the site serves, this plan and `claude-plugin-bundle*.md` deleted.

Related: docs/memory/plans/claude-site-skills.md, docs/memory/plans/claude-site-skills-steps.md, docs/memory/plans/claude-site-skills-connect-page.md, docs/memory/api/claude-connector-form.md, docs/memory/api/claude-plugin-refusal.md
