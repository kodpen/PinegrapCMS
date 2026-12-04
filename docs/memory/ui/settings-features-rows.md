---
name: settings-features-rows
description: Site Settings › Features below the Modules board: the folded rows Site search, Sharing buttons, Speed, Badge and the rest, their card ids, state lines and what moved into them
module: features_fold
---

## Which folded rows are below the Modules board?
- Folded rows (`pg_settings_fold()`, `settings-fold-rows.md`), one open, Site search first: Site search, Sharing buttons, Visitor notifications, Maps, Clicks and scrolling, Content approval, Speed, Images, Page revisions, Signature time stamp, Badge. Order, faces, state lines: `includes/fn/features_fold.php`. No "Other settings" card is left.
- Each row holds its card under its old id; the registry's section is named as the row: `pgset-search-tuning` (Site Search Type as `pg-seg`, Synonyms, Promoted Results), `pgset-sharing` (new: Setup as `pg-seg`, Simple shows the eight services as checkboxes in two columns, Advanced the code; no popover).
- Also `pgset-page-cache` (Speed: Page Cache and Page Lifetime, Prefetch Menu Links, Performance Monitoring), `pgset-images`, `pgset-revisions`, `pgset-signature`, `pgset-badge` (new: Default Badge Label).
- Speed's line says the page cache is off while Mobile view is on; off, Maps keeps its fields and its line says so. A row's own switches are `pg-switch` left of their label; units (%, pixels, days, seconds) are suffixes after the number in every language.
- Tests: `tests/settings_features_modules_test.php`, `tests/settings_features_fold_test.php`.

## What do the rows' lines and the save do at their edges?
- A data/config.php that cannot be written keeps the old page lifetime and is a warning, not an error (#13331): the other settings are stored, so the dialog reads the pane again and the save reaches the Site Log. Before, the dialog answered it as refused and stayed unsaved.
- Images' line reads the offered formats (`pg_features_fold_images_offered()`) before the 2026.11.0 delivery columns exist too: the defaults offer WebP and AVIF there. Before, it said "Pictures sent as uploaded" (#13331).
- Content approval's line names a channel only while the stored one is listed (not archived or deleted); otherwise the list shows None and nobody is asked (#13331).
- Default Badge Label is stored trimmed: a label of spaces drew an empty badge while the row said "No default label" (#13331).

Related: docs/memory/ui/settings-features.md, docs/memory/ui/settings-fold-rows.md
