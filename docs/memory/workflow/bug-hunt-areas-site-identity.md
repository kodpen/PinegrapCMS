---
name: bug-hunt-areas-site-identity
description: Bug hunt of the site's identity (2026-12-02): site name, logo, site icon, app icon, default share image, from Settings to every page's head; what it fixed, what read clean
module: site_icon
---

## What was the area?
- Where the site name, logo, site icon, app icon and default share image are set (Site Settings, the designer), how they are drawn, and how they reach a page's head (icon links, apple-touch-icon, manifest, og:image, og:site_name, Twitter card) on designer and classic pages.
- Not again: the head's title, description, canonical and robots (`bug-hunt-areas-seo-meta-output.md`), the document head of the panel windows (`bug-hunt-areas-document-head.md`).

## What did it fix? ("[iş] Bug hunt — site identity", #12958)
- A picture renamed in the File Manager, its file window or Edit File left Site Icon, Default Share Image, Organization Logo and Application Icon naming the old name: no favicon, an og:image answering 404, no JSON-LD logo. `pg_file_rename_follow_settings()` (`ui/site-picture-rename.md`).
- `/site.webmanifest`'s ETag left out the site's name, so a renamed site kept the old name in an installed home-screen icon (304 on every check): `pg_site_icon_etag()`.
- With an SVG site icon the visitor notification named `/apple-touch-icon.png`, which answers 404 for an SVG: `pg_site_icon_notification_icon()` names none then.
- The installed panel's manifest named `manifest_icon.php?size=N` with no version under a week's cache: a replaced Application Icon showed for up to a week. The addresses carry `&v=` now (`platform/app-manifest-name-icon.md`).
- The installed panel was called "PineGrap <site>": `pg_app_manifest_name()` writes "Pinegrap".

## What was read clean?
- The site icon's drawing, failure mark, router addresses, declared-link check and head links (`site-icon.md`); the five public pickers' search and save checks (`settings-public-image-pickers.md`); og:site_name and og:image escaping; the share card's logo and name in its signature.
- On a sandbox at 1440 and 390 px, light and dark: Site Settings, SEO, Site Icon and Social Sharing, and the home page with its icon links, manifest and share picture; nothing shifted or broke.

## What is left as it is?
- The SEO card's Site Icon line says "No site icon yet" while only an Application Icon is chosen: a test keeps it so.
- `manifest_icon.php` draws with Imagick or GD itself rather than `pg_process_image_file()`; the stored names are ASCII, so its `basename()` is safe.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/site-icon.md, docs/memory/ui/settings-public-image-pickers.md
