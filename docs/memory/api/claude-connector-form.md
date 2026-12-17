---
name: claude-connector-form
description: The directory's MCP connector submission: the URL pattern for per-customer addresses (pages read 2026-12-10, form seen 2026-12-11), what reviewers reject, what a site's server meets and lacks
---

## Can a site's server be listed without breaking the policy?
- By the pages, yes; the form itself says no for a customer's own domain (next section). The pages: a server whose URL differs per customer is one listing with a URL pattern, an anchored regular expression; each person enters their own URL and Claude takes it only when it matches (`claude.com/docs/connectors/building/authentication`, "Servers with per-customer URLs").
- "You can choose any option under Users connect to different URLs … in a new submission. A listing that uses one can be published only once it has the Verified label, and its review takes longer." Verified is not applied for: Anthropic escalates a listing to it.
- The checklist says "The MCP server domain should match your service". A site's API is Pinegrap's own code on the customer's domain.

## Is "URL pattern" offered to Kodpen? (form seen 2026-12-11, filled in 2026-12-17)
- It can be chosen, under a note (read in the Turkish interface): several URLs or a URL pattern are at present supported for partner servers only, and submitting one makes review take longer.
- A pattern that takes any domain is refused on Next (2026-12-17, `^https://[a-z0-9.-]+/mcp\.php$`): only the subdomain may vary, and the host name must end with the submitter's own domain with no variable part, as in `^https://[a-z0-9-]+\.mcp\.example\.com/mcp$`. The refusal does not name partners.
- So a site on a customer's own domain cannot be listed with a pattern. Owner (2026-12-17): the form is left and Anthropic is asked (`workflow/decisions-made-product-248.md`).
- The form's fields: `claude-connector-form-source.md` and `claude-connector-form-steps.md`. The answers proposed to the owner: `claude-connector-form-answers.md`; what is open: `claude-connector-form-open.md`.

## What do reviewers reject? (`/connectors/building/review-criteria`)
- One tool that takes both reading and writing methods; a tool without `title` and its `readOnlyHint` or `destructiveHint`; a name over 64 characters.
- A description that tells Claude how to behave, sends it to outside instructions, hides text or promotes something; generic errors; an answer far larger than its task.
- "Connectors that do the following aren't accepted: Transfer money, cryptocurrency, or other financial assets".

## What does a site's server meet, and what not?
- Met: one route a tool, titles and hints on all, names within 64 (`claude-plugin-tool-check.md`); OAuth 2.0 and Streamable HTTP; the documentation, privacy policy and support pages (`claude-plugin-listing-pages.md`); a test site (`claude-plugin-test-site.md`).
- Met since step KS2: a connection by sign-in is offered no route marked `moves_money`, on either address, and is refused one called by name (`api-plugin-scopes.md`).
- Met since step KS3: every offered tool was called once on a sandbox and the descriptions were read against the rejected patterns (`claude-connector-tool-run.md`).
- Not for the listing: the compact address `mcp_compact.php`, whose shared write tool stands for many writes (`mcp-compact-list.md`). The pattern names `/mcp.php` only.
- The form's acknowledgment that the server uses no AI model to make pictures, video or sound: met from the version carrying KS5b, which closes `workspace_messages_voice` to a sign-in connection (`api-makes-media.md`, `claude-connector-form-open.md`).

Related: docs/memory/api/claude-connector-form-source.md, docs/memory/api/claude-connector-form-steps.md, docs/memory/api/claude-connector-form-answers.md, docs/memory/api/claude-connector-form-open.md, docs/memory/api/claude-connector-listing.md, docs/memory/api/claude-plugin-refusal.md, docs/memory/plans/claude-site-skills.md
