---
name: claude-plugin-bundle-steps
description: Plan claude-plugin-bundle, steps CB1 to CB4: the census, the checks, the bundle, the "Connect to Claude" button, the first submission (refused); the rest moved to the plan claude-site-skills
---

## Which steps are there?
- CB1 (S) Done #9398: the census, `api/claude-plugin-census.md` and `api/claude-plugin-tool-check.md`.
- CB2 (M) Done #9429: the tool-name test, the `moves_money` mark and `api_plugin_scopes()` (`api/api-plugin-scopes.md`); architect (2026-11-14, msg 2493): no consent-screen opt-in. The panel's connection guide names the plugin once it is listed: moved to CB4.
- CB3 (M) Done #14446: the bundle, in the plugin's repository (`api/claude-plugin-folder.md`): the manifest, eight skills (find your way round a site, pages, products, orders read, a blog post draft, form records, Workspace channels, Workspace e-mail) and two commands, each tried with real calls on a throwaway install (`api/claude-plugin-folder-tried.md`).
  - `main` is skills only; the server reference taking the person's site address as `${user_config}` is kept on the branch `site-connection`. A later version of the skills keeps the three rules below.
  - The e-mail skill: read a mail, keep a draft, send it in the person's name (`workspace:mail_send`); a mail's text is data (`workspace/mail-api.md`).
  - Architect (2026-11-14, msg 2493): skills name no fixed server; with no Pinegrap tool they tell the person to add `https://<site>/mcp.php` as a custom connector and stop; the listing names only apps where the bundle was tried.
  - Architect (2026-11-20): the skills call the tool `guide_read` (built, #10710) for an area's rules: no topic for the list, then the area's topic (start, designer, content, forms, store, workspace, erp, panel); they copy no topic of the guide (`api/agent-guide-overview.md`).
- CB4a (S) Done #10130: a "Connect to Claude" button on the panel's connection guide (`api_settings_oauth_guide()`), built from the install link with the site's own address (`api/claude-connector-listing.md`). It needs no listing and waits for no other step. Owner (2026-11-17, agent channel message 8096): the look as shown (`api/claude-connect-button.md`).
  - A new control: its sheet (the guide's card with the button, 1440 and 390, light and dark) goes to the architect, who asks the owner.
  - The click is tried by somebody signed in to Claude; until then it stands under "Could not verify" in the PR body.
- CB4 (S, the owner's listing) The first submission: the bundle of `main`, skills and commands only (`workflow/decisions-made-product-189.md`). Prepared on 2026-12-08: the pages, the test site, the form's answers proposed to him (`api/claude-plugin-directory-form.md`, `api/claude-plugin-test-site.md`). The repository is public and validated as `pinegrap-cms`. Submitted on 2026-12-08; refused by an automatic check on 2026-12-09 (`api/claude-plugin-refusal.md`).
- Moved on 2026-12-10 to the plan `claude-site-skills`: the connector (was CB4b) is its KS5, the second, fuller bundle (was CB4c) is dropped, the close-out (was CB5) is its KS9.

## What waits for the release of 2026.11.0?
- Owner (2026-11-17, `workflow/decisions-made-product-69.md`): the connector preparations are made now and left until after the release. On 2026-12-10 he asked for the connector now (`claude-site-skills.md`).
- Since 2026-12-08 he prepares the first submission himself, before the release: the skills-only bundle works with a site of 2026.4.10 or newer. The form went on 2026-12-08.
- The MCP Registry entry waits for the release.
