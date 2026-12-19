---
name: panel-favicon-visitor-screens
description: Which screens of output_header_secure() show the site's own icon instead of the panel's favicon tile, and why
module: panel_favicon
---

## Which screens wear the site's icon?
- Screens of `output_header_secure()` (`pg_panel_favicon_visitor_screen()`). The way in and out always: sign-in, forgotten and set password, MFA, device limit, OAuth consent, logout, kiosk, picker frame. Any other screen of that frame: the site's icon unless signed-in staff (role below 3, `pg_panel_favicon_staff()`), who see the Dashboard tile (a panel screen's error, the print views, System Info).
- The site's icon is Site Settings › SEO › Site Icon without the manifest (`pg_panel_favicon_site_links()`); with none set no icon link is printed; installing prints none. The sign-in at a panel address is the site's login page and links the site icon itself (`site-icon.md`).
- Owner (2026-12-19): visitor screens take the site's own icon, so a tab does not reveal the software.

Related: docs/memory/ui/panel-favicon.md, docs/memory/ui/visitor-screen-title.md
