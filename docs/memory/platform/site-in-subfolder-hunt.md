---
name: site-in-subfolder-hunt
description: Bug hunt of a site installed in a subfolder of its domain (2026-12-22, #17943): the rule for a path an owner types, five fixes, what read clean, what is left
module: link_resolve
---

## What is the rule for a path the owner types?
- `PATH` is the site's folder (`/shop/`, or `/` at the root). A setting that takes "a path on this site" is typed with or without the folder; `pg_site_path_in_folder($address, PATH)` (`includes/fn/link_resolve.php`) puts it in front once. A full address, `//host`, a `#fragment` and a name without a slash stay as written.
- Only a path that starts with the whole folder name counts as carrying it: `/shopping` on a site in `/shop/` gets it.
- Reach for it wherever a stored path is joined to `HOSTNAME` or written into an `href`: scheme and host alone lose the folder, and `PATH` in front of a path that has it writes it twice.
- Not a fault: a short link or a pop-up address `/x` is "from the root" of the domain (a test pins it); `x` and `/shop/x` stay in the site.

## Which faults were fixed (#17943)?
- Cookie notice, "Cookie policy": `/privacy` opened `http://host/privacy`.
- Search, promoted results: a path typed with the folder was linked with the folder twice.
- Push message to visitors: `/shop` was stored without the folder, so the service worker opened the home page.
- Page as PDF: a relative link lost the folder, and `tel:` became `http://host/tel:…` (`pg_page_links_whole()`).
- A page's Canonical Address `/x`: the canonical link and `og:url` lost the folder, and `sitemap.xml` left out a page that named itself (`pg_page_canonical_href()`).

## What read clean?
- Install one folder deep (store template) and two deep (salon template), every public page and 369 panel pages: no address out of the folder or with it twice.
- Shop to the finished order, sign-in, registration, reset, My Account, comments, search, language prefix and `hreflang`, forms with an uploaded picture, booking request and booking widget, the ordinary links of every mail these write.
- Sitemap, robots, feeds, manifest, structured data, the panel's service worker scope, the calendar subscription address, a guest room's link, File Manager, the inline editor, Page Design Studio's "Open on the site" and "Preview on a phone".

## What is left?
- "Preview in a new window" of Page Design Studio writes the folder twice (#17954). Mails: `core/mail-page-addresses.md`.
- Not walked: "Share the prototype" with a draft page, a campaign mail sent to its end, an ERP invoice's public link, a site on IIS. nginx and Apache with PHP-FPM: `site-on-nginx-fpm-hunt.md`.
