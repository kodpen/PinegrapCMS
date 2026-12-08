---
name: claude-plugin-directory-form
description: The plugin submission form of Claude's directory (read 2026-12-08): six steps, the data handling questions with the answers proposed to the owner, the four confirmations, what follows a listing
---

## Which steps has the form?
- "Submit plugin" at `claude.ai/directory/manage/new/plugin`, six steps: Source, Content, Listing, Data handling, Compliance, Review and submit. Content and Listing fill from the validated repository and show nothing before.
- Source takes the repository (`owner/repo`), an optional plugin path and an optional branch or tag (empty follows the default branch), then Validate.
- Source checks: a README that says what the plugin does and which data it sends; a LICENSE file or a `license` field; an icon in `plugin.json`; a privacy policy address when it talks to a remote server; code that runs on the person's machine only from Verified organizations.
- No step read asks for a test account; whether Content or Listing does shows only after Validate.
- The first organization to submit a repository owns its listing. The owner chose the organization named Kodpen in the portal (2026-12-08).

## What does Data handling ask, and what is proposed?
- Personal data ("No", "Reads only", "Reads and stores"; data pulled through connectors counts). Proposed: "Reads only". The skills read orders, form records, Workspace messages and e-mail through the person's connector; the bundle and Kodpen store nothing, and what is written goes to the person's own site.
- A skill sending data to a service other than the declared connectors ("No", "Yes — listed in README"). Proposed: "No". The skills call only the tools of the person's own site. The skills-only bundle declares no connector, so "Yes" can be defended too; the README says where data goes either way.
- How long the service keeps data received from Claude ("Not retained", "Under 30 days", "Longer"). Proposed: "Not retained": Kodpen runs no server between Claude and the site.
- Meant for people under 18. Proposed: "No".
- The owner answers. The proposals went to him on 2026-12-08 with both readings of the first two.

## What does Compliance ask?
- A contact e-mail, not shown publicly: scan results and review questions go there.
- Four confirmations in the organization's name: the Software Directory Terms and the Directory Policy; that the privacy policy describes the data handled; that the plugin does not exfiltrate credentials or run code outside its declared MCP servers; that Anthropic may write to the contact address.
- Review and submit: "Auto-publish" is on unless changed. Automated checks run first and can hold or refuse the version.
- Only the owner accepts, confirms and submits (`workflow/decisions-made-product-69.md`); a session fills in nothing there.

## What is done once the plugin is listed?
- The note on `pinegrap.com/claude` that says the plugin is on its way to the directory is removed (`claude-plugin-listing-pages.md`).
- The panel's connection guide names the listed plugin (CB4 of `plans/claude-plugin-bundle-steps.md`).

Related: docs/memory/api/claude-plugin-listing-pages.md, docs/memory/api/claude-plugin-census.md, docs/memory/workflow/decisions-made-product-189.md
