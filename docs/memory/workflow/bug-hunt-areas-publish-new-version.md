---
name: bug-hunt-areas-publish-new-version
description: The publish-new-version bug hunt (2026-11-29, #12490): a live page's new version and the Publish check's Content group, what it fixed and what read clean
---

## What did the hunt read?
- `includes/fn/page_versions.php`, `assets/js/pg_designer_publish.js`, `pg_publish_content.js`, `pg_publish_findings.js`, `style_designer_versions.js`, with the callers they lean on (`page_bundles.php`'s publish plan, the save reply of `designer_screen.php`, `designer/page_load`).

## What did it fix?
- After a version was published, the live tab kept the base hash of the tree the bundle replaced; its next save was refused as changed by somebody else. `page_load` now answers `baseHash` and the part's `layStored()` takes it (`designer-new-version-publish.md`).
- A checked version whose draft the save did not write was still published by its bundle, and its tab closed with the changes left out. `PgDesignerPublish.saved()` keeps it (`designer-new-version-publish.md`).
- The Content group reported a link written in the text of a `footer`, `header` or `nav` node itself as a link to the page itself (`designer-publish-content.md`).

## What read clean?
- `page_versions.php`: the shape, the start and its race, the take-back and discard order, the publish answer.
- `pg_publish_findings.js`: the readers, the concept merge, the blocking table, ignore and split.
- The sheet's version ask ("Replace anyway" / "Cancel") and its result view.
