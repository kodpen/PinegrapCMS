---
name: private-label-panel-head
description: The panel's head with Private label branding on: how the Logo address picture is fitted into the top bar at each width, the tab title without a separator, the application name
module: output
---

## How is the brand's logo drawn in the top bar?
- `pg_panel_brand_logo(LOGO_URL, <site name>)` (`includes/fn/output.php`) prints `span.pg-brand-logo > img` inside the bar's own Dashboard link (and the Page Design Studio drawer's); the `alt` is the site's name.
- As it was given, never mirrored, in its own proportions (`object-fit: contain`): 36px high in the 50px bar, at most 149px wide, which is Pinegrap's own lockup, so the heading's width beside the search field holds (`panel-shell-foot.md`). A tall logo's place is at least 32px wide.
- Below 768px the logo takes what the menu button and the right hand cluster leave and is the only thing that gives way: a 200×60 logo is 110px wide at 390px, 64px with "Ask the assistant" on the bar, 32px at 320px.
- Pinegrap's own logo (`pg_logo_markup()`) is another branch and was never mirrored.

## What do the tab title and the application name say?
- `output_header()` and `output_header_secure()`: `<screen> - <host>`; `pg_panel_software_title()` gives '' under a private label, else "Pinegrap <version> | ".
- `<meta name="application-name">`: the organization name of Site Settings, else the host (`pg_panel_application_name()`); the Private label branding row has no name field. Without a private label "Pinegrap CMS". Visitor screens: `visitor-screen-title.md`.

## What did it fix?
- #17731 (PR #17837): `rotate3d(0, 1, 0, 180deg)` mirrored the logo's writing, a 40×40px box drew a 200×60 logo 12px high, the title read "Dashboard - | host", and the head said "Pinegrap CMS". The logo was also a list item and a link inside the bar's own link.

## Which test covers it?
- `tests/private_label_panel_head_test.php`.

Related: docs/memory/ui/brand-logo.md, docs/memory/ui/panel-top-bar-phone.md, docs/memory/ui/settings-appearance.md
