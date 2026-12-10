---
name: claude-plugin-overview
description: The Claude plugin "Pinegrap CMS" as a whole (2026-12-08): what it is, the decisions that bind it, its parts, which memory file holds what, how a skill or a later version is added
---

## What is it?
- A plugin bundle for Claude's directory, named `pinegrap-cms` and shown as "Pinegrap CMS": eight skills and two commands that work on a person's own Pinegrap site through that site's MCP server, with the person's own rights there.
- It lives in its own public repository, `kodpen/pinegrap-claude-plugin`, outside the product: no file of it is under `pinegrap/`, and a running site changes in nothing.
- Plan: `plans/claude-plugin-bundle.md`, steps in `plans/claude-plugin-bundle-steps.md`. Submitted to the directory on 2026-12-08, refused on 2026-12-09; what follows is `plans/claude-site-skills.md`.

## Which decisions bind it?
- A bundle, asked by the owner on 2026-11-14 (`workflow/decisions-made-product-51.md`).
- The first submission is skills and commands only, no server; the site's server goes as a connector beside it; a second, fuller submission follows the approval (`workflow/decisions-made-product-189.md`).
- The name `pinegrap-cms`, "Pinegrap CMS" (`workflow/decisions-made-product-190.md`).
- Who confirms and submits a form (`workflow/decisions-made-product-193.md`).
- The skills name no fixed server, call `guide_read` for an area's rules and copy no topic of the guide; the listing names only apps where the bundle was tried (`plans/claude-plugin-bundle-steps.md`, CB3).
- Nothing in the public repository tells of the product repository's process; no key, secret or customer data; English texts.

## Which parts are there?
- The bundle: manifest, skills (`site-tour`, `pages`, `products`, `orders`, `blog-post`, `form-records`, `workspace-channels`, `workspace-mail`), commands `/pinegrap-cms:connect` and `/pinegrap-cms:my-day`; the branch `site-connection` holds the version with the server reference.
- The public pages on pinegrap.com: `/claude` (setup), `/claude-privacy`, `/contact`.
- The test site for the directory's reviewers.
- The directory's form and the submission.
- In the product: the plugin scope set and the "Connect to Claude" button of the panel's connection guide (`api-plugin-scopes.md`, `claude-connect-button.md`).

## Which file holds what?
- Anthropic's rules for a bundle: `claude-plugin-census.md`. The site's tools checked against them: `claude-plugin-tool-check.md`.
- The repository, its files, each skill's tools: `claude-plugin-folder.md`. What was tried: `claude-plugin-folder-tried.md`.
- The pages: `claude-plugin-listing-pages.md`. The test site: `claude-plugin-test-site.md`.
- The form's steps and questions: `claude-plugin-directory-form.md`. What Validate says: `claude-plugin-directory-validate.md`. The facts behind each answer: `claude-plugin-folder-submission.md`.
- The submission, its stages and what follows: `claude-plugin-submission.md`. The refusal and the manifest warnings: `claude-plugin-refusal.md`.
- Skills a server serves itself: `claude-skills-over-mcp.md`. The connector form: `claude-connector-form.md`.
- The connector listing and the question to Anthropic: `claude-connector-listing.md`.

## How is a part added?
- A skill or a command: in the plugin's repository, tried with real calls on a throwaway install, `claude plugin validate . --strict` clean; its tools must be inside the plugin scope set. Then `claude-plugin-folder.md` and `/claude` on pinegrap.com name it.
- A new version reaches the directory by "Submit latest version" (`claude-plugin-submission.md`).
- A change to what the privacy policy claims goes to the owner before it is written.

Related: docs/memory/plans/claude-plugin-bundle.md, docs/memory/plans/claude-plugin-bundle-steps.md, docs/memory/api/claude-plugin-folder.md, docs/memory/api/claude-plugin-submission.md, docs/memory/api/claude-connector-listing.md
