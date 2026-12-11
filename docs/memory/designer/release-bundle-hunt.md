---
name: release-bundle-hunt
description: Bug hunt of release bundles (Bundles screen, page_bundles.php, #15089): what was fixed, what read clean, what was left
module: page_bundles_screen
---

## What did the hunt look at?
- The Bundles screen (`page_bundles.php`) and its module (`includes/fn/page_bundles.php`, `page_bundles_screen.php`) on a sandbox at 1,440 and 390 px, light and dark: the list empty and with one bundle of each status, a bundle with a new page, a replacement, a "changed since" row and a deleted draft, an empty bundle, a 100-character name with and without spaces, each dialog, and a refused settings save.

## What was fixed (#15089)?
- The reason a publish stopped (`failed_reason`) showed only in the bell line, never on the screen it opens: now an alert above the pages (`release-bundle-screen.md`).
- A Bundle settings save refused for its time still wrote the new name: now checked whole first (`pg_page_bundle_settings_refusal()`).
- On a phone both tables kept `.pg-card-table`'s 40rem and scrolled sideways, cutting a long name: `.pg-card-table-fit`.

## What read clean?
- The status labels and badges, the add/remove/delete paths and their race checks, the publish and take-back dialogs (a deleted draft shows as "Cannot be saved" and blocks Publish), the share dialog, the toolbar's buttons per status, no PHP notice or script error on any state.

## What was left?
- A dialog row's page name (`.pg-list-row-title`) is cut with an ellipsis on a phone beside its pill; the shared row's look, not the bundle's.
- A publish time set over the API with seconds is rounded to the minute by the next settings save; harmless.
