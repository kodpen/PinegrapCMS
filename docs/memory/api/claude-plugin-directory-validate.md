---
name: claude-plugin-directory-validate
description: What the directory form's Validate says of the Claude plugin (2026-12-08): passed with four warnings once named pinegrap-cms; the name pinegrap was refused as close to a listed connector
---

## What does Validate say of the bundle? (2026-12-08, `main` at `3d9a39c`)
- "Validation passed: 4 warnings", seven checks. The four warnings need no action: `documentationUrl`, `supportUrl`, `privacyPolicyUrl` and `icon` are read by the directory only. The icon is asked for at `.claude-plugin/icon.png`.

## Why is the plugin not named `pinegrap`?
- At `e4c4896` Validate said "Will be refused": the name `pinegrap` is "very close to directory connector pinegap"; the form offered to fix it or to submit and appeal. With `name` changed alone, the display name "Pinegrap" was refused the same way.
- `pinegrap-cms` with the display name "Pinegrap CMS" passes: tried on a throwaway branch, then taken on the owner's word (`workflow/decisions-made-product-190.md`).
- The plugin's name is the commands' prefix: `/pinegrap-cms:my-day`.

## How is a name tried without touching `main`?
- The form's repository field takes `owner/repo@branch`: push a branch with the changed `plugin.json`, validate it, then clear the branch field, validate `main` again and delete the branch.
- Validating submits nothing and accepts no terms; the draft stays in the browser tab.

Related: docs/memory/workflow/decisions-made-product-190.md, docs/memory/api/claude-plugin-directory-form.md, docs/memory/api/claude-plugin-folder.md
