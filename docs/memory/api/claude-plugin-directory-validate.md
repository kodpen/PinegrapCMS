---
name: claude-plugin-directory-validate
description: What the directory form's Validate said of the Pinegrap plugin (2026-12-08): no blocking issue, the name pinegrap would be refused as close to a listed connector, the name that passes
---

## What did Validate say of the bundle? (2026-12-08, `main` at `e4c4896`)
- Seven checks, no blocking issue. Four warnings need no action: `documentationUrl`, `supportUrl`, `privacyPolicyUrl` and `icon` are read by the directory only. The icon is asked for at `.claude-plugin/icon.png`.
- "Will be refused": the name `pinegrap` is "very close to directory connector pinegap"; the form offers to fix it or to submit and appeal. With `name` changed alone, the display name "Pinegrap" is refused the same way.
- Tried on a throwaway branch: `pinegrap-cms` with the display name "Pinegrap CMS" passes. The plugin's name sets the commands' prefix (`/pinegrap:my-day`).
- Which name it takes is the owner's; asked in the agent channel on 2026-12-08 (message 1190).

## How is a name tried without touching `main`?
- The form's repository field takes `owner/repo@branch`: push a branch with the changed `plugin.json`, validate it, then clear the branch field, validate `main` again and delete the branch.
- Validating submits nothing and accepts no terms; the draft stays in the browser tab.

Related: docs/memory/api/claude-plugin-directory-form.md, docs/memory/api/claude-plugin-folder.md
