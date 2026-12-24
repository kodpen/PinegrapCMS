---
name: release-bundle-try-again
description: A release bundle taken back can be tried again: the used drafts come back from the Recycle Bin, "Try again" makes one new bundle with the same replacements, what is said and left behind
module: page_bundles
---

## What does "Take it back" do with the drafts?
- Once every page came back, the drafts the publish had binned go back to Drafts (`pg_page_bundle_restore_drafts()`), so the design can be put right.

## What does "Try again" make?
- One new bundle with the same pages: a replacement stands for the same live page again, a new page is published under the address it had.
