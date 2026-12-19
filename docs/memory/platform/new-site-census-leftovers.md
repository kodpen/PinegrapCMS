---
name: new-site-census-leftovers
description: What a template at installation leaves of the starter site since ND10 (menu items, regions, folders taken; products, contacts, calendars, files kept) and a second template of the first
---

## What does a template at installation leave of the starter site?
- Measured with hello-pinegrap (Turkish starter): `pg_idt_remove_starter()` takes 181 pages and 50 page styles; since ND10 `pg_idt_remove_starter_leftovers()` then takes 144 of the 148 menu items, all 169 common regions and 10 of the starter's 27 folders (the answer's `removed` counts them; rules in `install-starter-leftovers.md`).
- Left on purpose: the 2 menus with 4 items (the home page, and a mega menu column to the template's kept `blog` page), 27 sample products, 7 contacts, 6 calendars, 3 campaign profiles, 212 files (96 design files) and the 17 folders still holding a file, a product's private folder or the e-commerce private folder setting.
- Before ND10 the menus kept 148 items, 106 linking to removed pages: never drawn (`pg_menu_item_shown()`), but dead rows in the menu editor; and 169 unused common regions and most starter folders stayed empty.
- The sample products (Donations, eBook, Software, Exam Fee, Leather Pen Case, Gift Cards, Membership Dues...) and their catalog folders show in the template's shop and in `sitemap.xml`.
- `visitor_content_hourly` keeps 2,671 sample statistics rows naming removed pages (not looked at on the Visitors screens).
- Not taken by the removal on purpose: `course`, `course_lesson`, `application_programs`, `volunteer_programmes`, `email_campaigns` and `page_revisions` page columns; none pointed at a starter page on the sandbox. `config.ecommerce_kvkk_page_id`, drafts and translations are taken since PR #16773 (`starter-removal-hunt.md`).

## What does a second template leave of the first?
- Measured: hello-pinegrap at installation, then pinegrap-store written by `pg_design_template_install()` with home (the writer the panel's template start and the Migration share; nothing is removed).
- Both designs stay: 37 + 37 pages, two page styles, both folder trees (`pinegrap_hello`, `pinegrap_store`), shared components 51 to 159, forms of both.
- The second's pages get a `-2` name where the first holds the name (giris-2, hesabim-2, sepet-2, e-posta-...-2).
- The first design's public pages stay online and in `sitemap.xml` (anasayfa, blog, iletisim, hakkimizda...) beside the new ones; only the home page moves.
- Two sets of account and e-mail pages: a link prefers the design of the page it is drawn on, then the home page's (`_pg_sw_preferred_style_ids()`).
- Taking the first away: the Page Design Studio's Delete of a design (`pg_designer_delete_design()`) bins the design with its live pages and clears it from folders; the menus, shared components and folders it brought are not touched (read from code, not run).

## What does a page deleted by hand leave behind?
- On the starter site, after binning blog-form and the staff pages folder and emptying the bin: menu items to the gone pages (9), form list and item view rows naming the gone form (`form_list_view_pages.custom_form_page_id` 11, `form_item_view_pages.custom_form_page_id` 5), one product's `submit_form_custom_form_page_id`.
- The starter site itself already ships orphan rows for pages it does not have (`pregion` 35, list view filters and browse fields, one photo gallery row); the removal's `$gone` sweep takes those.

Related: docs/memory/platform/new-site-census-starts.md, docs/memory/platform/new-site-census-deletes.md, docs/memory/platform/design-template-install-at-setup.md
