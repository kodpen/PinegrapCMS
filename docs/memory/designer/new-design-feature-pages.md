---
name: new-design-feature-pages
description: The feature pages (sign-in, account, password, search; cart, checkout, order with the shop) a new design's first save writes from hello-pinegrap when the site has none; my_account.php without the page
module: feature_pages
---

## What is written, and when?
- On the first save of a design from the New design window that was not opened from a template (Blank, Describe it, Figma, Canva, From a document, ZIP file, Pasted markup), the site's missing feature pages are written into that design (`pg_feature_pages_write()`, called from the save in `includes/designer_screen.php`). The census showed only a template start gave a site these pages (`platform/new-site-census-starts.md`).
- The types (`pg_feature_page_types()`): login, registration entrance, forgot password, set password, logout, my account, my account profile, change password, email preferences, search results; with the shop also shopping cart, express order (hello-pinegrap's Checkout), view order and update address book.
- A type counts as there when the site has a page of the classic type or a page carrying its widget anywhere but the recycle bin, drafts included (`pg_feature_pages_site_types()`). So a classic starter site, a template design or an earlier design's pages mean nothing is written twice. A template start writes nothing here.
- Which types a start leaves without a page: `pg_feature_pages_left($site_types, pg_feature_pages_start_types($start, $tpl), $shop)`, pure.

## Where do the pages come from?
- hello-pinegrap as it ships, never changed (`pg_feature_pages_template()`): the matching pages (`pg_feature_pages_template_keys()`) and their widgets, no shared part, catalog or contact group. A link card to a page not written (Inbox, Staff Directory, Staff Area) is dropped (`pg_feature_pages_prune()`). The Support Center keeps its page header and the search widget only.
- Each page is its main content framed in the new design: the root's classes and the run of shared parts, header or nav before the content and shared parts or footer after it, read from the design's home page (else its first page) (`pg_feature_pages_frame()`).
- Folders: `feature-pages` (public) and `members` (registration) under it (`_pg_tpl_folders()`). They are drafts when the design's frame page is a draft, so they go live with its Publish.
- Written through `pg_design_template_prepare_from()` (the template writer for a template array) and `pg_designer_save_page()`, the tab references resolved after; a failure takes back what was written and the save shows "The sign-in, account and search pages could not be added to the design…". Success adds the note "The pages the site was missing were added to the design: …".

## How do the starter layouts get there?
- The widgets hello-pinegrap leaves to the editor (`'tree' => 'starter'`) are built in the browser: the editor in add mode without a template prints `#sd-feature-starters` with `data-kinds` (`pg_feature_pages_editor_field()`), and `_sdFillFeatureStarters()` fills it with `_buildStarterTree()` per kind on save. No field, no pages.

## What does my_account.php answer without the page?
- `pg_my_account_answer()`: the page when there is one; else a signed-out visitor goes to the sign-in (`index.php?send_to=…my_account.php`) and comes back; a signed-in member gets the built-in screen (`pg_my_account_screen()`: My Profile, Email Preferences, Change Password when it has a page, Logout). Before, `go(false)` sent everybody to `/`, a 404 on a site without a home page.

## Tests?
- `tests/feature_pages_test.php`: types with the shop on and off, each start, the template keys, the prune, the frame, my_account.php's answer.

Related: docs/memory/designer/new-design-window.md, docs/memory/platform/new-site-census-starts.md, docs/memory/designer/design-templates-file-format.md
