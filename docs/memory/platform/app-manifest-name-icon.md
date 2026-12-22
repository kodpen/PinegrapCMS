---
name: app-manifest-name-icon
description: The installed panel's manifest (manifest.php): its name "Pinegrap <site title>" and the Application Icon's addresses, which carry the picture's version
module: site_icon
---

## What name does the installed panel carry?
- `pg_app_manifest_name(TITLE)`: "Pinegrap " and the site's title (Site Settings, SEO, Web Browser Title), so an operator holding several sites tells the icons apart. It read "PineGrap …" until the site-identity hunt (2026-12-02).
- A private-label site prints no link to `manifest.php` (`includes/fn/output.php`).

## Which icons does the manifest list?
- `pg_app_manifest_icons($chosen, $version, $maskable_shipped)` in `includes/fn/site_icon.php`. With an Application Icon (`config.app_icon`, Site Settings, SEO, Site Icon): `manifest_icon.php?size=192`, `?size=512` and `?size=512&purpose=maskable`, each with `&v=` and the first 8 letters of `pg_app_icon_version()` (name, modification time and length of the file).
- Why the version: `manifest_icon.php` answers with a week's cache. Before, the addresses never changed, so a replaced Application Icon was shown for up to a week.
- With none chosen: the shipped `assets/images/icon-192.png` and `icon-512.png`, and the maskable entry only while `icon-maskable-512.png` is there.

## How does manifest_icon.php draw a size?
- Imagick, else GD with the reader `pg_app_icon_gd_loader()` names (JPEG, PNG, GIF, WebP, BMP, and AVIF where PHP has it); a picture neither can read gives the shipped icon.
- A photo with an EXIF orientation is turned before it is fitted, in both libraries (`pg_image_apply_imagick_orientation()`, `pg_image_apply_gd_orientation()`): a phone photo chosen as the icon was drawn on its side (found with #17554). The cache name ends in `|upright`, so icons drawn before are drawn again. GD asks `pg_image_ensure_memory()` first; a picture too large gives the shipped icon.
- It draws into a copy of its own and moves it into `data/temp/app_icon/` when complete, so no request sends a half-written icon (cached a week).

## How is it tested?
- `tests/site_identity_test.php`; the hostless addresses in `tests/panel_manifest_origin_test.php`.

Related: docs/memory/platform/site-icon.md, docs/memory/ui/panel-offline-and-install.md
