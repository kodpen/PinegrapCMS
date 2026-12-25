---
name: release-bundle-carried-over
description: "I have carried the changes over" on a "Changed since" page of a release bundle: who changed what since the copy, the state the answer is for, its history line, a planned time held back
module: page_bundles_again
---

## What does the answer do?
- `live_state` becomes the page as the person saw it, so a planned release goes out by itself; a later change holds the bundle again (`pg_page_bundle_carried_over()`, #19884). Before, a page a colleague kept correcting could never go out at its time (#19199).

## Which state is it for?
- The row posts the whole state it was drawn with (`seen`). When the page changed again meanwhile the answer is refused and the new change is in the list.
- The whole state (`pg_page_bundle_seen_hash()`) is tree, title, description and the settings a replacement carries; the copy's own `live_state` (`pg_page_bundle_state_hash()`) has no settings. Both fit the column and never equal each other. Empty and switched-off settings are left out, so a new setting column changes no hash.
- "Changed since" now also counts a setting changed on both sides on the screen, in the API and in the time's warning; before only the publish said it.

## Where do "who" and "what" come from?
- `pg_page_bundle_changes()`: the live page's revisions since the one the copy was made from (found by its state, else by time), and the page itself for a change of the Pages list, which writes no revision. At most 30 revisions are read, only for a changed page.
- "See the changes" opens the live page in the editor with `&compare=<revision>` (`page-revisions-history-panel.md`), in the same tab: a tab left open would lock the page and hold the bundle. With no layout change it is "Open the page", as the comparison shows the layout only.

## Where is the answer kept?
- In the audit trail (type `release_bundle`, actions `carried_over` and `try_again`), read by the screen's History card for name and time (`pg_page_bundle_history()`), and in the Site Log. No table or column of its own.

## What happens to a publish time?
- Still to come, or passed but not yet met by the job: the bundle goes out at the next run.
- Held back already: the job cleared the time, and the settings say "a bundle that cannot go out whole stays open", so the answer asks for a new time or a publish by hand. The old reason is cleared once no page is in the way.

Tests: `tests/page_bundles_again_test.php`. Related: docs/memory/designer/release-bundle-time.md, docs/memory/designer/release-bundle-tables.md, docs/memory/api/api-design-bundles.md
