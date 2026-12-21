---
name: claude-site-skills-connect-page
description: Plan claude-site-skills, steps KS8b and KS8c: the address box on pinegrap.com/claude that takes a person to Claude with their own site's address, the answer of the site it reads
---

## What is asked?
- Owner (2026-12-21, `workflow/decisions-made-product-273.md`): no router for the protocol; a page on pinegrap.com routes the person. Why no router: that file.

## What does the page do?
- On `/claude`, above the manual steps. Screen in words: one line of text, then the box "Your site's address" and the button "Find my site" in one row, the answer under them. English, the page's language.
- The page's own script does it in the browser. pinegrap.com's server takes no part: the address is never read from the page's query string, never sent to pinegrap.com and never stored.
- The entry: `https` only (a bare host gets `https://`), a folder is kept (`example.com/shop`), a user name is refused.
- It asks `<address>/.well-known/oauth-protected-resource<folder>/mcp.php`, the address `pg_oauth_resource_metadata_url()` builds, with no credentials and an 8 second limit.
- A fitting answer is JSON whose `resource` is an https address ending in `/mcp.php` on the host that answered. The page then shows the site's name (`resource_name` without its " MCP") and that address, and a link "Connect to Claude" built as `pg_oauth_claude_connect_link()` builds it (`api/claude-connect-button.md`): new tab, `rel="noopener"`. The person presses it; the page never moves them by itself.
- Anything else gets one text: no Pinegrap site with sign-in answers at this address, what to check (https, the version, the API switched on in Site Settings, a sign-in application) and that the panel's own "Connect to Claude" button does the same.

## What does the site answer today?
- Read in code (2026-12-21), not tried from another origin: `pg_oauth_well_known()` (`includes/oauth/endpoints.php`) sends `pg_oauth_resource_metadata()` with `Access-Control-Allow-Origin: *`; 404 while the API or sign-in is off (`pg_oauth_gate()`). The address needs the site's router.
- So no product change is expected. A step that finds one needed stops and asks the architect.

## What does KS8b change?
- A test pins what the page relies on: the document's address for a site at the root and in a folder, `resource`, `resource_name`, the open origin header, the 404 when sign-in is off. Where a part cannot be reached by a unit test, a sandbox run says so in the PR.
- From a page on another origin, on a sandbox: the request answers and the script can read it. Read on `main` whether 2026.4.10 answers the same; the page names the first version that does.
- `api/claude-connect-page.md` is written: what the page reads, the rules above, the version.

## What does KS8c change?
- The box on `/claude`, by a session on the owner's direct word, as that page was published (`api/claude-plugin-listing-pages.md`); the owner reads the texts first. Tried against the test site and against an address that is no Pinegrap site.
- If pinegrap.com's security headers stop the request (`connect-src`), the step says so and asks before changing them.
- An MCP Registry entry stays with KS5, after the release.

Related: docs/memory/plans/claude-site-skills.md, docs/memory/plans/claude-site-skills-steps-2.md, docs/memory/api/claude-connect-button.md, docs/memory/api/claude-connector-form.md, docs/memory/workflow/decisions-made-product-273.md
