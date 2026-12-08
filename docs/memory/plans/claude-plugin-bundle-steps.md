---
name: claude-plugin-bundle-steps
description: Plan claude-plugin-bundle, steps CB1 to CB5: the census, the checks, the bundle and the "Connect to Claude" button (done), the first submission as skills only, the connector, the second submission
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
- CB4 (S, the owner's listing) The first submission: the bundle of `main`, skills and commands only (`workflow/decisions-made-product-189.md`). Prepared on 2026-12-08: the pages, the test site, the form's answers proposed to him (`api/claude-plugin-directory-form.md`, `api/claude-plugin-test-site.md`). The repository is public and validated as `pinegrap-cms`. Submitted on 2026-12-08; scan passed, publishing requested on 2026-12-09, a reviewer is awaited (`api/claude-plugin-submission.md`).
  - Once listed: the note on `pinegrap.com/claude` goes, and the panel's connection guide (`api_settings_oauth_guide()`) names the plugin, a product PR of its own.
- CB4b (S, on Anthropic's answer and the owner's yes) The site's server as a connector with a URL pattern, and an MCP Registry entry (`api/claude-connector-listing.md`).
- CB4c (M, some time after the approval) The second, fuller submission, from the version on `site-connection`; policy 3F is taken up then.
- CB5 (S) Close-out, after CB4c: the rules into `api/`, this plan deleted.

## What waits for the release of 2026.11.0?
- Owner (2026-11-17, `workflow/decisions-made-product-69.md`): the connector preparations are made now and left until after the release.
- Since 2026-12-08 he prepares the first submission himself, before the release: the skills-only bundle works with a site of 2026.4.10 or newer. The form went on 2026-12-08.
- The line in the panel's connection guide lands with 2026.11.0 or later; the MCP Registry entry waits for the release.
