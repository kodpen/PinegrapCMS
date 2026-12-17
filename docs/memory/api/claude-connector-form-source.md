---
name: claude-connector-form-source
description: The connector form of Claude's directory, opening it and its first step Source (seen 2026-12-11): who may open it, the server, the four URL options with their fields, the sign-in choices
---

## Who opens the form, and where?
- `claude.ai/directory/manage/new/connector`. On a Team plan only an organization Owner: a member's account is sent back to the Submissions list, which tells it to ask an owner (`claude.com/docs/directory/publish`: the Directory permission for members is Enterprise only).
- Seen on 2026-12-11 with the Owner account of Kodpen, in the Turkish interface: the names below are the pages' English ones, or a translation where the pages have none.
- Seven steps, not the ten of the page `/connectors/building/submission`: Source, Content, Listing, Test & launch, Data handling, Compliance, Review and submit. Every step opens from the step list with the earlier ones empty. The draft is kept in the browser tab until it is closed.
- The Claude app's built-in browser lets a session read these pages but not click or type on them (seen 2026-12-17): a person fills the form in.
- No step takes a test account or a password. The steps after Source: `claude-connector-form-steps.md`.

## What does Source ask?
- The server: "Add custom connector", or one of the custom connectors the account already has. The tool list is taken from it; without one nothing can be submitted.
- URL configuration, four options: "Everyone uses the same URL" (the default), "Multiple URLs", "URL pattern", "Customer-specific URL".
- "URL pattern" opens two fields: the regular expression (200 characters at most) and "Test URL", a real URL that matches it, used in review to verify the server. Its note, and the rule that the host ends with the submitter's own domain: `claude-connector-form.md`.
- With a server chosen the step shows its tools and resources (375 and 3 on 2026-12-17) and what it detected: sign-in required, OAuth with a client ID metadata document, the three probes answered 401, 200, 200.
- "Customer-specific URL" opens a URL template with `${user_config.key}` for the part each customer fills in, and for that part a title, an example value, a description and the allowed characters ("Lowercase": lowercase letters, digits and hyphens, 63 at most; "Mixed case"; "Custom"). Its note: at present for partner servers only, and a longer review.
- Authentication requirement: "Always required" (default), "Required when the server asks", "None". OAuth client: "Dynamic client registration" (default), "Client ID metadata document", "Anthropic-held client credentials", "Installing organizations provide their own OAuth clients". Extra request headers and a static header can be added.

Related: docs/memory/api/claude-connector-form.md, docs/memory/api/claude-connector-form-steps.md, docs/memory/api/claude-connector-listing.md
