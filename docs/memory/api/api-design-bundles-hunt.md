---
name: api-design-bundles-hunt
description: Bug hunt of the Site API's release bundle routes (/design/bundles): what was fixed, what read clean, what was left
module: page_bundles
---

## What did the hunt look at?
- The routes of `includes/api/resources/design_bundles.php` and their rows in `api_schema()`: list, read, add a page, remove a page and its POST twin, publish, take back, each write's dry run and its 409 codes.

## What was fixed (#16654)?
- A `replace`, `leave` or `kept` id that is no page of this bundle (another bundle's item, or a page id sent for an item id) was passed over: the publish then answered `bundle_changed_since` again, the take-back went ahead. Now 422 on that field.
- A publish refused under the bundle's lock because somebody published or took the bundle back meanwhile answered 409 `bundle_empty` with the message "The bundle cannot make that change now.": now `bundle_state`; deleted meanwhile, 404.
- A take-back refused under the lock answered `bundle_take_back_failed` ("try again") for a bundle already taken back, or a page published since the API's check: now `bundle_state`, or `bundle_pages_kept` listing the pages.
- A remove whose page somebody removed meanwhile answered 409 `bundle_state`: now 404, as before the lock.

## What read clean?
- The list: status filter as an enum, then the cursor by id below the last one, newest first; no bundle skipped or repeated. `page_count` counts every item in the list and in one bundle alike.
- Every field of `DesignBundle` and `DesignBundlePage` is sent (the test compares the keys); user ids 0 are null.
- Every write's checks run before `api_dry_run_stop()`; the dry runs write nothing. Add: the screen's own checks (`pg_page_bundle_add_copy_check()`, `..._add_draft_check()`), one of the two ids or 422. Remove: only a waiting item of this bundle (the DELETE has `bundle_id` in its WHERE).
- The publish's refusal order and the take-back's (kept, then editor lock) match the memory; the API's acting session is `''`, as the screen's, so the dry run's `locked` pages are the screen's.
- The lock is given back in `pg_page_bundle_with_lock()`'s `finally`; `gone` is 404, `busy` 409 `bundle_busy`. `pg_page_bundle_as_person()` gives the old session name back.
- `DELETE /pages/{id}` answers a bundled draft 409 `release_bundle_held`, an experiment's variant `experiment_variant_held`.

## What was left?
- A page sent in `leave` or `replace` that is not "changed since" was published as if no choice was sent. Architect (2026-12-19, agent channel note 39): now 422 on that field, on the API and the screen alike (`api-design-bundles.md`).
- The API's checks run before the lock, so a dead publish is finished only by the write; its dry run may list a claimed item the write then gives back. Harmless.
