---
name: site-kit-publish
description: What a run's site kit sets up beyond its tabs (SC3b): sign-in region and cart link in the header, the contact form on the plan's contact page, the switches at Publish
module: site_kit
---

## What goes in the run's header?
- The kit's `header_widgets` (answered as rows: key, id, name): the sign-in region always, the cart link only with the shop part (the shop only with the shop on). `_sdSiteRunKitPlace()` puts them in one `d-flex` box (layer "Account") at the end of the header's navbar collapse, after the menu, else its container, else the header (`pure.headerPlace()` in `style_designer_siterun.js`), and marks the header changed. Never twice.
- Their settings (`login_page_id`, `account_page_id`, `cart_page_id` …) are `tab:<key>` until the save gives the pages ids, as every kit setting (the cart's next pages, the e-mail pages).

## What does the plan page standing for the contact page get?
- The kit's contact form: `pg_site_kit_for_plan()` keeps the contact page's `custom_form` widget (made on no page, `stood` => 'contact') and its form settings (`stood_forms`). The run sends each plan page's draft tab (`tab`, the tab named by its address); `tab_links` makes every `{{tab:contact}}` (inbox and conversation lists, form pickers) name that tab.
- The answer's `stood` (key, tab, widget, formSettings filled) is placed by `pure.formPlace()`: in place of the page's Form band (a `custom_form` reference), else in a section before the footer. The page takes the contact page's form settings: conversation page, notification and reply e-mail pages. The Form band's row stays unplaced.

## What does Publish set up for the kit?
- `_sdSiteKitParts` (the answer's `kit_parts`) is the bridge's `kit()`: the Publish sheet sends `designer/template_setup` with `kit` instead of a template (`pg_site_kit_setup_template()`).
- The switches the pages need (`pg_site_kit_features()`: forms for a page with a form, commerce with the shop) are listed above the pages under the kit's own note ("The pages the site needs to work use these: …") and switched on before the save, once (`kitDone()`). No page is replaced: the kit's names are unique against the site's. Unlike a template's, it runs after a Save too.

## Tests?
- `tests/site_kit_publish_test.php`: the switches, the stood form and tab links, rows by key, the header and form placing in Node, the wiring.

Related: docs/memory/designer/site-kit-run.md, docs/memory/designer/site-kit.md
