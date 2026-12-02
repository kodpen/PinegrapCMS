---
name: new-site-census-starts
description: Census ND1 (sandbox): where a new site's sign-in, account, cart, search and e-mail pages come from per design start, and what a site with none of them answers
---

## How was it measured?
- `tools/setup_sandbox.sh`, then the installer posted again per case with `design_template` and the layouts `StyleDesigner.starterTree()` builds in a browser, so the second request (`install_action=design_template`) ran as on a real install. A site without pages: the starter site with every page and page style passed to `pg_idt_remove_starter()` and no design written.
- The 56 shipped templates were read with `pg_design_templates()` and each page tree walked for the widget kinds of `pg_sw_page_type_widgets()`.

## Where does each feature page come from?
- The starter site (the Design step's "Install with the classic sample site (advanced)", or "later"): classic page types, one of each (login, registration entrance, my account and its sub-pages, forgot, set and change password, search results, shopping cart, express order, the checkout chain, order receipt), and its e-mails as pages in a private folder.
- A template: its own designed pages carrying the widget of each type. All 56 have login, registration, my account, forgot, set and change password and search results. 30 of 56 also have the cart, express order and order view (their shop pages `requires` the shop). E-mails are template pages in its private folder (hello-pinegrap: 8).
- Blank, Describe it, Figma, Canva, From a document, ZIP file and Pasted markup: none. Describe it writes only the pages of its chips (`pg_site_brief_page_keys()`: home, about, services, products, portfolio, team, courses, events, booking, pricing, blog, faq, donate, contact); the imports write the pages they bring.

## How does the code find the page?
- `get_page_type_url($type)`: a page of the classic type first, else a viewable page carrying its widget (`pg_sw_page_type_widget_url()`), preferring the design of the page asked from, then the home page's design.
- A sign-in with neither falls back to the panel's own sign-in form (`get_login_screen()`); the other account types have `get_*_screen()` fallbacks in `includes/fn/forms.php`, except my account.
- E-mails: a designed widget's `*_email_page_id` chooses the page; with none the software sends its built-in text.

## What does a site with no pages answer? (measured)
- `/` 404 until a page is marked home. `my_account.php` went 302 to `/` (so 404) before ND9.
- forgot password, change password, registration entrance, logout and shopping cart: 200, the software's plain screens with no design.
- Site sign-in: the panel's sign-in form. Site search: no search results page, so nothing to search on.

## What does this mean for a start on the first day?
- Only a template start gives a site the account, search and (for 30 templates) shop pages. Any other start leaves the person adding the widgets by hand, or the plain screens above answering.
- Since ND9 the first save of a design from any other start writes the missing pages from hello-pinegrap, and `my_account.php` no longer answers 404 (`designer/new-design-feature-pages.md`).

Related: docs/memory/platform/new-site-census-leftovers.md, docs/memory/platform/new-site-census-deletes.md, docs/memory/platform/design-template-install-at-setup.md, docs/memory/designer/system-widget-page-types.md
