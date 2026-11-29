---
name: designer-new-version-publish
description: Publishing a live page's new version from the Publish sheet (NV3): its row, the save then the bundle's publish, "Replace anyway" or "Cancel", the tab moves
module: page_versions
---

## How does a new version show in the Publish sheet?
- Its draft's row has state `version`, not `held` (`_pgPublishRows()` asks `_pgVersionDraft(p)` before the bundle hold); the badge reads "Replaces <live page>" (`replaces`). A plain bundle's draft stays a held row.
- Checked at opening only on its own tab (`PgDesignerPublish.defaults()`: it replaces a page on the site). The draft tab's "Publish" button (`#sd-publish-page`) is shown for a version's draft and opens the sheet; other held drafts have none.

## What does Publish selected do with it?
- `plan()` puts a checked version in `versions` (never in `publish`) and makes `save` true. The sheet's one save runs first and saves the draft as a draft, so the bundle publishes what the tab shows.
- Then, after the editor took the reply in (`setTimeout`, baselines first), each version the save wrote goes in turn to `bridge.version.publish(key, replace, done)`, the part's `publish()`: `designer/version_publish` (`page_id` = the draft, `replace`).
- A version whose draft the save did not write (no `draft` state in the reply's `pages`) is not published: `PgDesignerPublish.saved()` lists it under "kept". Before #12490 its bundle published the stored draft and closed the tab with the unsaved changes.
- `pg_page_version_publish()` reads the version, takes the bundle's lock, reads the shape again under it (a page added or a time set makes it a plain bundle: refused, published from the Bundles screen only) and runs `pg_page_bundle_publish_locked()` with `choice[item] = replace` when asked. The answer (`pg_page_version_publish_answer()`, pure): `ok`, `error`, `changed`, the ids.
- The editor sends its collaboration key (`session_key`), since it has the draft open: `pg_page_bundle_acting_session()` holds it for the run (cleared in `finally`) and the bundle's check and write ask `pg_collab_may_edit_page()` with it. Other callers (Bundles screen, the timed job) pass none: every lock counts.

## What if the live page changed since the version was started?
- The bundle's check asks (`plan.ask`), nothing is written, the answer has `changed` and "The page on the site was changed since this version was started." The sheet draws in the row's place that line, "Replace anyway" (danger) and "Cancel"; the other rows and Publish selected are off meanwhile.
- Replace anyway publishes it again with `replace`; Cancel leaves it a draft (listed under the drafts). When no ask is left the result view shows.
- Another refusal (page open elsewhere, the save's own text, the lock held) is a toast from the part; the version stays a draft.

## What happens in the editor after a publish?
- The part forgets the version (versions block, its bundle hold), closes the draft's tab (the live tab selected when it was open) and lays the page as the site has it onto an open live tab (`layStored()`: `_pgContentLay(…, true)`): changes held unsaved on the live tab were made on the page it replaced and are dropped.
- `layStored()` also sets the tab's `baseHash` from `page_load`'s answer. Before #12490 the live tab kept the replaced tree's hash and its next save was refused as changed by somebody else (`designer-collab-base-version.md`).
- The bundle module bins the used draft and writes the Site Log (`release-bundle-publish.md`); the result lists the live page's name under "on the site now".

## How was it checked?
- `tests/page_versions_test.php` (answer, acting session, lock and shape order), `tests/designer_publish_sheet_test.php` (row, plan, saved, outcome), `tests/designer_versions_test.php` (the part's call, tab moves, base hash).
- Sandbox (#12092): start, the draft tab's Publish, the ask, Replace anyway and Cancel, at 1440 and 390, light and dark.

Related: docs/memory/designer/designer-new-version-tab.md, docs/memory/designer/designer-new-version-server.md, docs/memory/designer/designer-publish-sheet.md
