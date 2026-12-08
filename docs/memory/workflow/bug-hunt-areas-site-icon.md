---
name: bug-hunt-areas-site-icon
description: Bug hunt of the site icon and the installed panel's icon (2026-12-08): favicon, apple-touch-icon, site.webmanifest, manifest.php, manifest_icon.php; what it fixed, what read clean, what was left
module: site_icon
---

## What was the area?
- `includes/fn/site_icon.php`, `get_site_icon.php`, `manifest.php`, `manifest_icon.php` and the Site Settings, SEO, Site Icon rows (Site Icon, Application Icon: `includes/settings/prep.php`, `seo.save.php`); `router.php` read only.
- Read before, on 2026-12-02: `bug-hunt-areas-site-identity.md`.

## What did it fix? ("[iş] Bug hunt — site icon")
- An AVIF Application Icon (the picker offers AVIF) gave the installed panel Pinegrap's shipped icon: `manifest_icon.php`'s GD readers had no AVIF. `pg_app_icon_gd_loader()` asks `imagecreatefromavif` where PHP has it.
- `manifest_icon.php` wrote a size straight into its cache file: a request arriving while another drew the same size sent the half-written file, cached for a week. It draws into a copy of its own and moves it into place.
- Two requests drawing a replaced site icon at once (a cached page's favicon and apple-touch-icon asked together) shared `icon-<size>.draw.png`: one moved or overwrote the other's copy, so a request answered 404 or stored a cut-short icon. `pg_site_icon_draw_temp()` gives each draw its own name.

## What was read clean?
- Addresses and sizes (`pg_site_icon_item_size()`), head links and the declared-link check, the manifest's body and validator, the failure mark, the save's checks and the draw on save, the SEO card's Site Icon line, the installed panel's name, icon addresses, start_url and scope.

## What is left as it is?
- With an SVG site icon the router still sends `/apple-touch-icon.png` to `get_site_icon.php`, which answers 404, so a Files picture of that name is not served. The router is held by other work and the case is rare.
- A PNG source smaller than 512 px or not square is drawn as it is and declared at the size asked; the help text asks for a square of at least 512x512.
- The site manifest lists the PNG sizes even when the source could not be drawn (failure mark); the head then links none, so only an installed copy meets the 404.

Related: docs/memory/platform/site-icon.md, docs/memory/platform/app-manifest-name-icon.md, docs/memory/workflow/bug-hunt.md
