---
name: decisions-made-product-190
description: Decisions made, product part 190 (2026-12-08): the Claude plugin is named pinegrap-cms, shown as "Pinegrap CMS", because the directory refuses a name close to a listed connector
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-189.md`.

## What is the Claude plugin called? (owner, 2026-12-08, agent channel message 1190)
- Before: `name` `pinegrap`, `displayName` "Pinegrap"; the commands were `/pinegrap:my-day` and `/pinegrap:connect`.
- Why asked: the directory form's Validate said both the name and the display name "will be refused" as very close to a listed connector, "pinegap" (`api/claude-plugin-directory-validate.md`). The other way was to submit as it was and appeal.
- Owner (2026-12-08): "Pinegrap CMS yap".
- Decided: `name` `pinegrap-cms`, `displayName` "Pinegrap CMS". The commands are `/pinegrap-cms:my-day` and `/pinegrap-cms:connect`.
- Done the same day: `main` of the plugin's repository at `3d9a39c`, Validate "passed: 4 warnings", and the three command names on `https://pinegrap.com/claude` published.
- Unchanged: the page's title "Pinegrap for Claude", the repository's name, the server name `pinegrap` in the `claude mcp add` example (a connector's name, not the plugin's), the product's name.
- The branch `site-connection` still carries the old name: it takes the new one when the second submission is prepared (step CB4c of `plans/claude-plugin-bundle-steps.md`).
- For running sites: nothing changes; the bundle is outside the product.

Related: docs/memory/api/claude-plugin-directory-validate.md, docs/memory/api/claude-plugin-folder.md, docs/memory/api/claude-plugin-listing-pages.md, docs/memory/plans/claude-plugin-bundle.md
