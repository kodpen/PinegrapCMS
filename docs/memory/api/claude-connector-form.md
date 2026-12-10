---
name: claude-connector-form
description: The directory's MCP connector submission (read 2026-12-10): the URL pattern for per-customer addresses, the form's ten steps, what reviewers reject, what a site's server meets and lacks
---

## Can a site's server be listed without breaking the policy?
- Yes, by the pages: a server whose URL differs per customer is one listing with a URL pattern, an anchored regular expression; each person enters their own URL and Claude takes it only when it matches (`claude.com/docs/connectors/building/authentication`, "Servers with per-customer URLs"; `/directory-vs-custom`, "Per-tenant URLs").
- "You can choose any option under Users connect to different URLs … in a new submission. A listing that uses one can be published only once it has the Verified label, and its review takes longer." Verified is not applied for: Anthropic escalates a listing to it.
- Open: the pages' example is the vendor's own subdomain, and none says whether a pattern may take any customer domain. On 2026-12-08 the form showed "URL pattern" as open to partner servers only (`claude-connector-listing.md`); the page read on 2026-12-10 does not say so. Step KS5 looks at the form first.
- The checklist says "The MCP server domain should match your service", and the form asks whether the underlying API is the submitter's own. A site's API is Pinegrap's own code on the customer's domain.

## Which steps has the form? (`/connectors/building/submission`)
- Ten: Connection (one URL, or "Users connect to different URLs"), Tools (synced from the server; a tool without a title or hint is flagged), Listing (name, a one-liner of 200 characters, a description of 2,000, categories, documentation, privacy policy, support, icon, a permanent slug), Use cases, Company, Authentication, Data handling, Test & launch (a confirmation that every tool was run), Compliance (seven acknowledgments), Review and submit.
- Under a pattern Claude signs in by a client-ID metadata document or by registering itself; credentials held by Anthropic cannot be used. A site offers both (`api-oauth-server.md`).

## What do reviewers reject? (`/connectors/building/review-criteria`)
- One tool that takes both reading and writing methods; a tool without `title` and its `readOnlyHint` or `destructiveHint`; a name over 64 characters.
- A description that tells Claude how to behave, sends it to outside instructions, hides text or promotes something; generic errors; an answer far larger than its task.
- "Connectors that do the following aren't accepted: Transfer money, cryptocurrency, or other financial assets", and one of the seven acknowledgments is on financial transactions.

## What does a site's server meet, and what not?
- Met: one route a tool, titles and hints on all, names within 64 (`claude-plugin-tool-check.md`); OAuth 2.0 and Streamable HTTP; the documentation, privacy policy and support pages (`claude-plugin-listing-pages.md`); a test site (`claude-plugin-test-site.md`).
- Not met: a connection by sign-in is offered the routes marked `moves_money` once their scope is ticked (`api-plugin-scopes.md`). Step KS2 of `plans/claude-site-skills-steps.md`.
- Not for the listing: the compact address `mcp_compact.php`, whose shared write tool stands for many writes (`mcp-compact-list.md`). The pattern names `/mcp.php` only.
- Not done: every offered tool run once, and the descriptions read against the rejected patterns (step KS3).

Related: docs/memory/api/claude-connector-listing.md, docs/memory/api/claude-plugin-refusal.md, docs/memory/api/claude-plugin-tool-check.md, docs/memory/plans/claude-site-skills.md
