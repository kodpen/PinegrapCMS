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
- The answer's `stood` (key, tab, widget, formSettings filled) is placed by `pure.formPlace()`: in place of the page's Form band (a `custom_form` reference), else before the footer. The page takes the contact page's form settings: conversation page, notification and reply e-mail pages. The Form band's row stays unplaced.

## Does a placed widget stand in a section?
- Always: the sketch puts a widget's reference straight under the page, so the section comes from the widget's own layout or from around it. `sectioned()` in `style_designer_siterun.js` looks for a container in the placed layout and in the components it holds (`contained()`): one without gets a section and a container, one with its own is placed as it is.
- The contact form brings none (hello's contact page holds the section). It gets the built sections' spacing (`PGSketchBuilder.rhythm()`), the text sections' column (8 of 12) and an H2: the words of the Form band's box in the sketch, else "Write to us".
- Before (#18916) it replaced the Form band bare: a child of `<body>` at x = 0, and the page scrolled 8 px sideways by its row's gutters. Of the 36 pages a run made (shop, blog and inbox on) it was the only one, measured at 320, 390, 631 and 1440 px. A site made before keeps its page as it is.

## What does Publish set up for the kit?
- `_sdSiteKitParts` (the answer's `kit_parts`) is the bridge's `kit()`: the Publish sheet sends `designer/template_setup` with `kit` instead of a template (`pg_site_kit_setup_template()`).
- The switches the pages need (`pg_site_kit_features()`: forms for a page with a form, commerce with the shop) are listed above the pages under the kit's own note ("The pages the site needs to work use these: …") and switched on before the save, once (`kitDone()`). No page is replaced: the kit's names are unique against the site's. Unlike a template's, it runs after a Save too.

## Tests?
- `tests/site_kit_publish_test.php`: the switches, the stood form and tab links, rows by key, the header and form placing and the section rule in Node, the wiring.

Related: docs/memory/designer/site-kit-run.md, docs/memory/designer/site-kit.md
