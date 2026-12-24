---
name: release-bundle-screen
description: The Bundles screen (page_bundles.php): the list, a bundle's pages with "Changed since", its dialogs, Publish and Take back, Remove and Delete
module: page_bundles_screen
---

## Where is it, and who reaches it?
- `page_bundles.php` at the root, built as `page_experiments.php` is: `validate_area_access($user, 'designer')` (roles 0 and 1), a liveform for notices, posts back to itself with `validate_token_field()`.
- Without `id`: the list (name, status badge, pages, publish time, changed) and New bundle (a dialog with the name). With `id`: one bundle, a pages card and a sticky Summary card.
- At phone width nothing scrolls sideways: the list puts the status badge, "Pages: n" and the publish time under the name, a bundle's rows put "New page"/"Replaces …", the status and Remove under the draft's name; the wide columns are `d-none md:d-table-cell` (architect, agent channel message 6918).
- Both tables carry `.pg-card-table pg-card-table-fit`: alone, its 40rem scrolled the one column sideways on a phone (#15089).
- Main menu: Page Design Studio row (21) › Bundles, after Experiments, drawn for role < 2 as the screen's gate; the screen marks row 21 (NV5). Also reached from the bell line and the preview's Close; no link from Pages.

## What does one bundle show?
- Each page: the draft's name with its Edit link (`pg_page_edit_url_by_id()`), "New page" or "Replaces <live page>", and its status: "Changed since" (a warning badge), "Waiting", "Written to the site", "Left out", "Stays as it is", "Taken back" or "Not published" (`pg_page_bundle_item_status_label()`).
- Under a "Changed since" page, a row of its own: who changed what, "See the changes" and "I have carried the changes over" (`release-bundle-carried-over.md`). Below the pages, a History card with those answers and a second try, once there is one.
- Summary: status, new pages, replacements, how many changed since, publish time with who set it ("By hand" when none), who made it, who published it, who took it back.
- Why the last publish stopped: an alert above the pages with the bell line's title and `failed_reason`, while the bundle holds drafts (`pg_page_bundle_screen_failure()`, #15089).
- Remove reaches one hidden form below the table through its `form` attribute.

## Which dialogs are there?
- Add a copy of a page: `pg_page_bundle_copy_choices()`, the live visual-design pages not in the bin, without an open experiment and without a replacement waiting in an open bundle.
- Add a draft: `pg_page_bundle_draft_choices()`, visual-design drafts that are no open experiment's variant and not in an open bundle. A draft whose own publish time was cleared gets the notice "Its own publish time was cleared: the bundle publishes it." (B4).
- Bundle settings: name and publish time (`data-pg-datetime data-pg-calendar-inline`, read by `pg_page_bundle_time_from_form()`: empty 0, not a time -1). The popup calendar (410 px) did not fit the dialog on a phone, so it opens in the dialog's flow under the field. A refused save writes nothing: `pg_page_bundle_settings_refusal()` checks name and time first (#15089).
- The three show only while the bundle is open or scheduled; Delete while open, scheduled or taken back, with a confirm saying the drafts stay in Drafts (B6).

## What does the screen leave to other steps?
- The Publish sheet's held row (RB2b) is in the editor.

## Where are Publish and Take back?
- First in the toolbar (#10557): Publish / "Publish the rest" and "Take it back", opening the module's dialogs (`release-bundle-dialogs.md`). On a bundle taken back, "Try again" (`release-bundle-try-again.md`).
- "Preview the bundle" in the toolbar opens the bundle's preview in a new tab while it holds a waiting draft (`release-bundle-preview.md`).

## Which name does a bundle's page carry?
- `pg_page_bundle_items()` names each page through `pg_page_bundle_page_label()`: a page in the Recycle Bin by its own name, not the parked `pgbin_<id>_` one; a page deleted for good as `#<id>`, never `""`. Every message, dialog and log line reads these names (#10048).
