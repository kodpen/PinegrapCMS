---
name: claude-plugin-folder-submission
description: The directory's plugin submission form against the Pinegrap bundle: the facts each data-handling answer rests on, what only the owner gives, what the owner still owes
---

## What does the submission form ask?
- Six steps: Source, Content, Listing, Data handling, Compliance, Review and submit (read by the architect in the owner's portal, 2026-12-08). Content and Listing come from the validated repository, so `plugin.json` and `README.md` are the listing.
- Source checks: a README saying what it does and what data it sends, a LICENSE or `license`, an `icon` in `plugin.json`, a privacy policy URL when it talks to a remote server; code that runs on the person's machine only from Verified organizations. The bundle runs none.

## What facts answer "reads or stores personal data"?
- The skills read records that can hold personal data through the person's own site: orders (names, addresses, e-mail), form records, Workspace messages and e-mail conversations. The bundle stores nothing; what is read sits in the Claude conversation.
- They write to the site after a dry run and a yes (page settings, products, stock, form records, drafts, messages, cards, approved e-mails). The answer is the owner's.

## What facts answer "sends data to another service"?
- The only server is the one in `.mcp.json`: the address the person enters, their own site. No skill names another address or tool; `files_create` fetches only a file or address the person gives, on the site's side.

## What facts answer "how long the service keeps data"?
- Kodpen runs no service in between and receives nothing. The site keeps its own records and the connection (an `api_devices` row with `oauth_client_id`) until the person or an operator ends it.

## What facts answer "intended for users under 18"?
- The bundle is for people who run or work on a Pinegrap site with an account there; nothing is aimed at children.

## What does only the owner give?
- A contact e-mail; the four Compliance confirmations (terms and policy, the privacy policy describes the data, no credential exfiltration or code outside the declared MCP servers, contact about the submission); the four Data handling answers.

## What does the owner still owe?
- Confirm `icon.png` (the mascot) or give another square PNG/JPEG; `claude plugin validate` accepts it.
- `termsOfServiceUrl`: no address was chosen; the pages do not say whether the directory needs one.
- The pages `/claude` and `/claude-privacy` on pinegrap.com (written by another step); leave to push the bundle's commit; making the repository public.
- A test site with an account and sample data, at least three example prompts, the plugin submission and the separate connector submission, accepting the terms.
- An install line (`/plugin install pinegrap --marketplace <owner>/<repo>`) needs a `marketplace.json`; the directory does not ask for one, so the README has none.

Related: docs/memory/api/claude-plugin-folder.md, docs/memory/api/claude-plugin-census.md, docs/memory/api/api-oauth-server.md
