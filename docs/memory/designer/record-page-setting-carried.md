---
name: record-page-setting-carried
description: The update to 2026.11.0 carries a classic record page's own access setting over to its record widget, once a site (11.0.473): which widgets, the mark, the Site Log, the System Status chip
module: record_page_access
---

## What does the step do?
- `upgrade_2026_11_0_record_page_access()`: a page whose `form_item_view_pages.submitter_security` is 1 (collection A; B holds a layout alone) gives its record widget `access_control` = `submitter_only`. A widget set to `logged_in` or `submitter_only` stays. Data only.
- Architect (2027-01-01): a written `public` is overwritten too, because the conversion wrote it by itself; a page closed by mistake is opened with one select.

## Which widgets are meant?
- Those showing the form the classic row names, whatever the page's type is now. Where none does, all record widgets of a page still of type `form item view`; on another type the row is a leftover (`pg_record_access_widgets()`, pure).
- A widget's settings exist once, in `shared_components.system_region_config`: drafts, bundles and History only refer to it. So the layouts looked through are the page's own, its `page_revisions` and the drafts that stand for it in a release bundle, other components in between included.
- A widget several pages show is one widget: the setting holds on all of them, a page without the classic setting too (no layout is rewritten in an update). Site Log and System Status name all its pages and say that opening it opens every one; for one alone, "Make a copy for this page" first.
- A page without a classic row is never looked at.

## Why does it run only once?
- `config_text` `record_page_access` holds when it ran and the pages with their widgets, an empty list too. A run that finds the row writes nothing, so a page opened afterwards stays open. Widgets, Site Log and mark are one transaction.

## Where is it told?
- Site Log: the pages by name, fifty a line. A note under "What changed on this site".
- System Status, "Access of Record Pages" (short "Record pages"): grey, not scored, each page linked to the Page Design Studio. It is there for 30 days after the update; a page leaves it once its widget is set otherwise, or in the Recycle Bin. Without such a page neither says anything.

## What is made anew?
- The kept pages (`pg_page_cache_bump()`) and the record rows of those pages in `search_items`; the version's last step asks for the whole index.

Tests: `tests/record_page_access_step_test.php`.

Related: docs/memory/designer/form-list-viewer-filter.md, docs/memory/release/last-step-of-the-version.md, docs/memory/release/long-steps-place-in-database.md
