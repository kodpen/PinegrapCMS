---
name: claude-plugin-folder-submission
description: The facts in the Pinegrap bundle that each data-handling answer of the directory's plugin form rests on, what only the owner gives, what is still open before the submission
---

## Where is the form itself described?
- Its steps, its questions and the answers proposed to the owner: `claude-plugin-directory-form.md`. This file holds the facts in the bundle those answers rest on.

## What facts answer "reads or stores personal data"?
- The skills read records that can hold personal data through the person's own site: orders (names, addresses, e-mail), form records, Workspace messages and e-mail conversations. The bundle stores nothing; what is read sits in the Claude conversation.
- They write to the site after a dry run and a yes (page settings, products, stock, form records, drafts, messages, cards, approved e-mails). The answer is the owner's.

## What facts answer "sends data to another service"?
- The bundle on `main` declares no server and names no address: the skills call only the tools of the site the person connected themselves. `files_create` fetches only a file or address the person gives, on the site's side.

## What facts answer "how long the service keeps data"?
- Kodpen runs no service in between and receives nothing. The site keeps its own records and the connection (an `api_devices` row with `oauth_client_id`) until the person or an operator ends it.

## What facts answer "intended for users under 18"?
- The bundle is for people who run or work on a Pinegrap site with an account there; nothing is aimed at children.

## What does only the owner give?
- A contact e-mail; the four Compliance confirmations (terms and policy, the privacy policy describes the data, no credential exfiltration or code outside the declared MCP servers, contact about the submission); the four Data handling answers.

## What is still open before the submission?
- Done on 2026-12-08: the icon (the mascot), the pages `/claude` and `/claude-privacy` (`claude-plugin-listing-pages.md`), the test site with sample data (`claude-plugin-test-site.md`).
- The owner's: the repository public, the fresh `admin` password, the form's answers and confirmations, the submission; the connector submission after Anthropic's answer (`claude-connector-listing.md`).
- `termsOfServiceUrl`: no address was chosen; the form's first step does not ask for one.
- Example prompts: `/claude` and the README carry them; whether the form's Listing step asks for more shows only after Validate.
- An install line (`/plugin install pinegrap --marketplace <owner>/<repo>`) needs a `marketplace.json`; the directory does not ask for one, so the README has none.

Related: docs/memory/api/claude-plugin-folder.md, docs/memory/api/claude-plugin-directory-form.md, docs/memory/api/claude-plugin-census.md, docs/memory/api/api-oauth-server.md
