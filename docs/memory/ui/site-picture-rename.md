---
name: site-picture-rename
description: A picture renamed in the File Manager or its file window keeps Site Icon, Default Share Image, Organization Logo, Application Icon and catalog photos naming it (pg_file_rename_follow_settings())
module: files
---

## What does a rename change in Site Settings?
- The settings store a file's name. A rename in the File Manager (`explorer_rename`, `includes/explorer/handle_items.php`), the file window (`handle_file_window.php`) or the All Design Files list's quick edit (`pg_design_file_form_save()`) calls `pg_file_rename_follow_settings($old, $new)` after the files row is written.
- It rewrites `config.og_default_image`, `organization_logo` and `app_icon` (`pg_file_rename_setting_columns()`, each only where the column exists) and the settings text `site_icon` when they held the old name; the pure part is `pg_file_rename_setting_changes()`.
- Symptom fixed (site-identity hunt, 2026-12-02): a renamed logo left the pages with no favicon, og:image naming an address that answered 404, no logo in the JSON-LD and the shipped panel icon.
- Then the catalog: `products` / `product_groups.image_name` and `file_name` of both gallery tables (`pg_file_rename_catalog_statements()`), compared byte for byte, since the collation finds "kase.jpg" for "kaşe.jpg". Before, a renamed photo left its products with a broken picture.

## What does it leave?
- The Fediverse Avatar (its icon inside the `ap_settings` JSON) and names typed into page content are not followed; the old address can be kept (`platform/file-rename-redirect.md`).
- A move to another folder keeps the name, so nothing changes; a file moved to the Recycle Bin is parked under `pgbin_<id>_…` and shows as missing in the field (`settings-public-image-pickers.md`).

## How is it tested?
- `tests/site_identity_test.php`: the changes for a name, the catalog statements, and the doors' wiring.

Related: docs/memory/ui/settings-public-image-pickers.md, docs/memory/platform/site-icon.md
