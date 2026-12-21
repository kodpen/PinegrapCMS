---
name: record-page-lookup-cost
description: pg_ap_record_page() finds a record page without reading every page tree (record view ids, binary LIKE, decoded tree confirms); Submitted Form screen cost before and after
module: activitypub_outbox
---

## What does pg_ap_record_page() read?
- First the form's record view components (`pg_ap_record_view_ids()`: `shared_components` whose config is a `form_item_view` of the form, any access). None: it answers null with no page read.
- Then only the standard pages in an unarchived folder whose tree may name one of them (`pg_ap_tree_names_sql()`), in page id order; each is still confirmed on its decoded tree (`pg_sw_page_widget()`), public folder, public view, no viewer filter. The answer is the same as before.

## Why not read every page tree?
- It decoded every standard page's tree on each call. The Submitted Form screen (`edit_submitted_form.php`) calls it for "View on the page" on every open, so the screen's time grew with the number and size of the site's designed pages, not with its submissions (problem report: 225 of 281 opens slow on one site).
- Measured on a sandbox with 400 designed pages of about 150 KB tree each and a form of 20,000 submissions, 49 fields: open 620 ms before, 95 ms when the form has no record view, 220 ms when its record view sits on the last page. The lookup alone: 655 ms to 130 ms, and to 0 ms with no record view.
- The same function serves the ActivityPub sweep, record lists of a tree and the API's record view, which get the same gain.

## Why a binary LIKE?
- `tree LIKE CAST('%"sharedId":N%' AS BINARY)`: under the column's collation three LIKE patterns read the 60 MB of trees in 1.5 s, binary ones in about 0.1 s. `LIKE BINARY` works too but MySQL 8 warns that the `BINARY` operator is deprecated.
- The pattern also matches a longer id (930 for 93) and the id written as a string; the decoded tree decides.

## What did the screen not grow with?
- Submissions, form_data rows and files: opening and saving a submission of a 20,000-record form took 70 ms and 150 ms. Every panel screen also pays about 60 `information_schema` column probes for the menu (cut by the schema cache file, PR #17239, not this screen's).

Related: docs/memory/designer/record-view-staff-preview.md, docs/memory/platform/performance-monitor-cost.md
