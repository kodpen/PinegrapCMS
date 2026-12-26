---
name: site-features-off-hunt
description: Bug hunt of a site with its modules switched off (2026-12-22): a save that lost page type settings, sitemap, mails, API refusals, the designed product page; what read clean, what was left
module: page_type_pane, cron, widgets_catalog
---

## What was walked?
- A seeded sandbox (shop, ERP, Workspace, forms, calendars, ads), each module off alone and all together: 350 panel screens as administrator and as a role-3 user with every right, 460 site pages (classic starter and five templates) signed out and in, every GET route of the Site API, the jobs.
- Each edit form and settings pane saved with all on, then with all off, and the database compared.

## What was fixed (PR #17930)?
- Edit Page of a page whose module is off (a cart, a calendar, a form list…) opened on "Standard", and any save made it a standard page and deleted its type's settings, calendars and filters. `pg_page_type_user_may_set()` now answers no while the type's module is off (`pg_page_type_module()`, the types `select_page_type()` hides): no picker is drawn and the save keeps type and settings. The designer's Page Type pane says why.
- A Search Results page saved with the shop off lost "Search Products", its group, its detail page and the tag cloud keywords: `pg_page_type_search_results_post()` puts the stored values back.
- sitemap.xml listed products, product groups and events of a closed module, the site search index the events: pages that draw nothing.
- Back-in-stock and expiring store credit mails wait while the shop is off (`pg_cron_waits_for_shop()`); a due abandoned order mail is cancelled.
- The API said "does not hold the orders:read permission" to a key that holds it. A shop or calendar route answers 503 (an order route only while the shop holds no order, or when it sells: `shop-off-what-is-owed.md`) "The shop is switched off on this site." / "Calendars are switched off on this site." (`api_scope_module_off()`).
- A designed product page (Catalog Detail) still drew the product with "Add to Cart": it is in `pg_sw_feature_off()` now.

## What read clean?
- Edit User, Create User, Import Users and the API's user writes keep the rights, calendars and ad regions of a closed module. Edit Contact, Edit Product, Edit Calendar, menu items, short links, auto dialogs and every settings pane save without loss.
- Main menu, screen chips of the command search, dashboard cards, bell lines, manifest shortcuts, Visitor Report: no link into a closed module but on that module's own screens. With the Workspace off its menu row leads to Chat, Flows and Data on purpose.
- A shop alone sells: an order with offline payment completes with ERP, Workspace, forms, calendars and ads off.
- All jobs run without an error with everything off. Forms off closes the panel's Forms screens only; forms on pages go on working, as the Features row says.

## What was left?
- #17962 the command search finds products, offers, forms and calendars of a closed module; #17963 a campaign profile with an order action cannot be saved with the shop off; #17964 Create Short Link and Auto Dialogs offer the shop's choices. #17806 was open before.
- API routes of the ERP and the Workspace answer 404 "No such endpoint." while off, as their modules are not merged.
- Not tried: the Recycle Bin, exports and imports run with a module off, WhatsApp and SMS sends (no provider), a card payment, a subscription renewal, Pinegrap AI's answers (no key).

Related: docs/memory/ui/settings-features.md, docs/memory/designer/feature-off-widget-badge.md, docs/memory/ui/page-shared-form.md
