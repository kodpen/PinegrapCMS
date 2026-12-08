---
name: user-docs-publish-sheet
description: Publishing pinegrap.com documentation pages with the editor's Save and Publish sheet (2026-12-08): rows never ticked, the check that takes an example address in a code sample for a dead link
---

## What do Save and Publish do in the editor?
- Save stores the design; a page marked Draft stays off the site, and a signed-out visitor who opens its address is sent to the sign-in page.
- Publish opens a sheet that lists every page of the design, ticks only the changed ones, runs a check on each and publishes the ticked ones in one go with "Publish selected".
- A new page is made from a page tab's menu (Duplicate, then Page settings: Page Name, Draft, and Page Title and Meta Description under Search Engines), saved as a draft, read as a signed-out visitor would not see it, then published.

## Which rows are never ticked?
- A row that says "Replaces …": it is somebody's new version of a live page (on 2026-12-08 the home, features and download pages), not documentation work.
- "Take every page of the design off the site" is never pressed.
- Before "Publish selected", read the ticked rows: only the pages this round changed.

## Which finding of the check is false?
- An example address inside a code sample (`pre` with `code`) is reported as a link to a page that is gone, and marked blocking: the row is unticked and takes "Publish anyway" with a reason, which goes to the Site Log.
- Seen on the pages `design` (`/about`, `/team`) and `pages` (`/example`) on 2026-12-08, when only a Docs menu link was added to them.
- The reason given says the truth: the addresses are examples in a code sample, and what the round changed.
- It is a fault of the check, reported to the owner; no issue is open for it.

## How is a link put on every page's Docs menu?
- The editor switches pages without a reload and keeps each tab's unsaved tree, so the same change is applied page by page and published once from the sheet.
- After it, read each page signed out: the menu's link count and which link is marked current.

Related: docs/memory/workflow/user-docs-writing.md, docs/memory/workflow/user-docs-pages.md
