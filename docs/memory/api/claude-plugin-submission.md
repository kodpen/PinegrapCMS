---
name: claude-plugin-submission
description: The Claude plugin's first submission to the directory (2026-12-08): what went, the scan's findings, the publishing request, the stages it passes, what follows the result
---

## What was submitted, and when?
- 2026-12-08, from the organization Kodpen in the portal: "Pinegrap CMS" (`pinegrap-cms`) v1.0.0, repository `kodpen/pinegrap-claude-plugin`, `main` at `3d9a39c`, 8 skills and 2 commands, no code that runs on the person's machine.
- Data handling as proposed (`claude-plugin-directory-form.md`): "Reads only", "No", "Not retained", "No".
- Compliance: the organization's contact e-mail as the form filled it in, and the four confirmations in Kodpen's name, ticked on the owner's word (`workflow/decisions-made-product-193.md`).
- The last step showed only a summary of the five steps before it: no further terms, no fee, no field for an account.

## Why is "Auto-publish" off?
- The Source step has a box "Auto-publish passing versions", ticked by default. It was unticked before the submission: an approved version then waits for the owner's Publish instead of going live by itself.
- The architect's choice, told to the owner the same day; he turns it on under the submission's Settings if he wants it.
- The submission's page says of it: "Doesn't apply for now: each version can go live or wait for an Anthropic reviewer".

## Which stages does a submission pass?
- Submitted, Security scan, In review, Live. Since 2026-12-09 it stands at In review: the scan passed and v1.0.0 waits for an Anthropic reviewer.
- The review can hold or refuse the version; approval is not promised. Results and a reviewer's questions go to the contact e-mail.
- Its page is under Submissions in the portal: tabs Overview, Usage, Listing, Review, Versions, Settings; buttons Edit, "Submit latest version", "Copy public link", "Withdraw submission".

## What did the scan say of v1.0.0?
- "Scan passed": validation with one note, the directory policy with two warnings, the security scan in two minutes. The findings are under Versions.
- The note (`ASSETS_PASSED_UNREAD`): `.claude-plugin/icon.png` went through without being read as code.
- The warnings name fields of `plugin.json`: `documentationUrl`, `privacyPolicyUrl`, `supportUrl` (`UNKNOWN_KEY`) and `icon` (`UNKNOWN_KEY_CROSS_TOOL`). Each says "No action needed": Claude Code ignores them at load time, the directory reads them for the listing. They stay.

## What does the Publish button do while a reviewer is awaited?
- The Overview shows "Request publishing" (the version's row under Versions shows "Publish"): the click is recorded as a request for the reviewer and publishes nothing.
- Pressed on 2026-12-09 by the architect on the owner's direct word ("Evet, bas"). The page then read "Publish requested. Your request is waiting for an Anthropic reviewer."

## How does a later commit reach the directory?
- The directory reads the repository for new commits about every six hours. "Set up push updates" (a push webhook) is offered and was not set up.
- A new version is sent with "Submit latest version".
- Not known: whether a commit pushed during the review changes the version under review. Until it is, `main` of the plugin's repository is left alone but for a fix the review asks for.

## What follows the result?
- Approved: not known whether the request alone makes it live or one more Publish is needed; the owner looks at its page. Once live, the note on `pinegrap.com/claude` goes and the panel's connection guide names the plugin (CB4 of `plans/claude-plugin-bundle-steps.md`).
- Held or refused: the reason comes to the contact e-mail; the owner passes it to the architect.
- A reviewer who asks for the test account gets it from the owner (`claude-plugin-test-site.md`); no session writes a password into a form or a message.

Related: docs/memory/api/claude-plugin-directory-form.md, docs/memory/api/claude-plugin-directory-validate.md, docs/memory/api/claude-plugin-test-site.md, docs/memory/workflow/decisions-made-product-193.md, docs/memory/plans/claude-plugin-bundle.md
