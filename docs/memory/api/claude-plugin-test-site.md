---
name: claude-plugin-test-site
description: The test site Anthropic's reviewers sign in to for the Claude plugin: what it holds, which build it runs, how Claude was connected to it and what was tried, what the owner still does
---

## What is the test site?
- A site of the owner's, kept for the directory's reviewers. Since 2026-12-11 it runs a build of `development` that serves the skills (`mcp-skills.md`). Its address and its accounts are not written in this repository.
- It holds a sign-in application named Claude under Application Access, Workspace switched on with a sample channel, sample orders and a form record, so that each skill of the bundle finds something to read.
- Its timed job runs each minute from a scheduled task of the machine it stands on.
- No session reads its configuration file or its database: it is the owner's site, not a sandbox.

## Which account do reviewers get?
- The `admin` account, under a fresh password the owner sets before a reviewer gets it; given only through the submission form, never by e-mail (`workflow/decisions-made-product-189.md`). The form has no field for it (`claude-plugin-directory-form.md`): how it is given when a reviewer asks is his to say.
- A new password ends every connection of the account, so the reviewers find no connection of ours.

## What was tried from Claude?
- 2026-12-08: the organization's custom connector to the site was connected from Claude with the `admin` account: the consent screen came with its default rights, Allow returned to Claude, and Claude listed 347 tools. No chat: that Claude account had no usage left.
- The site's Connected applications screen showed the connection with its rights and "Last used".
- 2026-12-11: connected again from another member's Claude account for the skills trial, 375 tools; a chat loaded two skills and their reads answered (`claude-skills-trial.md`).
- A connector's sign-in is per Claude account: a member who has not connected sees it as "Needs authentication".
- Not tried: the organization's "Automatic connection", which a site does not offer (`claude-org-automatic-connection.md`).

## What does the owner still do?
- The fresh `admin` password.
- The form went on 2026-12-08 (`claude-plugin-submission.md`); the line above still stands, for a reviewer who asks.

Related: docs/memory/api/claude-skills-trial.md, docs/memory/api/claude-plugin-directory-form.md, docs/memory/api/claude-org-automatic-connection.md, docs/memory/plans/claude-plugin-bundle.md
