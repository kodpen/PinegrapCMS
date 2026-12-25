---
name: release-bundle-try-again
description: A release bundle taken back can be tried again: the used drafts come back from the Recycle Bin, "Try again" makes one new bundle with the same replacements, what is said and left behind
module: page_bundles_again
---

## What does "Take it back" do with the drafts?
- Once every page came back, the drafts the publish had binned go back to Drafts (`pg_page_bundle_restore_drafts()`, #19884). Before, the design was in the Recycle Bin and could only be published as a page of its own, under "home[2]" (#19198).
- Their regions, form and the stylesheets and scripts limited to them come with them: the bin changes only the page's folder and name.
- The item keeps the page as it is after the take-back in `live_state` (the whole state, `release-bundle-carried-over.md`), so a change made on the site before "Try again" is "Changed since".

## What does "Try again" make?
- An open bundle with the same pages, "Spring" then "Spring (2)" (`pg_page_bundle_try_again()`): pages that came back, and those a partly published bundle never wrote. A page left out or kept on the site is not in it.
- A replacement stands for the same live page, the home page too; a new page keeps the address it had. A publish time of the draft's own is cleared.
- Who may publish a bundle may try one again (roles 0 and 1).

## What if a draft is not there any more?
- It is said by name and the rest goes on (`pg_page_bundle_again_text()`): deleted for good, published by itself, its live page off the site, an open experiment, another open bundle. A deleted new page's name comes from the audit trail.
- A name taken meanwhile: the draft comes back as "x[1]", and the message names both.
- With no page left nothing is made, and the answer gives the reasons.

## Why is there only one new bundle?
- The bundle's lock is held; a second press waits for it up to 3 seconds and answers with the bundle the first one made. `pg_page_bundle_again_found()` finds it by its items: only trying again gives a draft the live page it stood for. A bundle of new pages alone is found by all of them, since a draft can also be added by hand.
- Afterwards the old bundle shows "Open the bundle it is tried again in". Deleting the new bundle brings "Try again" back.

## What stays as it is?
- After a take-back the live page still names the draft's own stylesheets (`page_copy_parts`), as before.

Tests: `tests/page_bundles_again_test.php`. Related: docs/memory/designer/release-bundle-publish.md, docs/memory/designer/release-bundle-carried-over.md
