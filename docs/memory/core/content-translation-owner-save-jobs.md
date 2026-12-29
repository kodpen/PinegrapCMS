---
name: content-translation-owner-save-jobs
description: Translate on save for one record (product, group, offer, form, service, shipping method, mailing list, calendar event, album, photo, menu): its scope, one item read again, which saves open a job
module: translate
---

## What happens when one is saved?
- `pg_tr_owner_auto_saved($type, $id, $user_id)` (`includes/fn/translate.php`): for the languages with "Translate on save" and a ready Pinegrap AI, Claude or Google engine (`pg_tr_auto_languages()`, served languages only), `pg_tr_auto_update()` opens one job per language, with the same lock and open-job guard as a page save and no engine call during the save.
- The scope is `product:<id>`, `product_group:<id>`, `offer:<id>`, `form:<page id>`, `booking_service:<id>`, `shipping_method:<id>`, `contact_group:<id>`, `calendar_event:<id>`, `campaign_profile:<id>`, `gallery_album:<folder id>`, `gallery_photo:<file id>` or `menu:<menu id>` (`pg_tr_saved_owner_types()`).
- With no engine ready the item is not read again, but for a product's or group's pictures ([[picture-text-record-rows]]).

## What is read again?
- `pg_tr_extract_owner()` (`includes/translate/content.php`) reads only that item and replaces only its uses (`pg_tr_store_owner_type()` with `$only`): a product or group by `pg_tr_catalog_owner_segments()`, an offer by its messages, a form by `pg_tr_form_owner_segments()` (title, confirmation message, sender's e-mail subject and plain-text body, field labels, help texts, options). A disabled product, group or offer keeps no uses and opens nothing.
- A product brings its pictures' alt texts (owner type `product_picture`) and its form: title, questions, help texts, options (`product_form`).
- The whole catalog and forms are still read by "Scan for new texts" on their group.

## Which saves open a job?
- Product: Edit Product, Add Product (each new product, and the set in group mode), the API's product create and update, and its pictures' alt texts.
- Product group: Edit Product Group, Add Product Group, the API's create and update.
- Offer: every save through `_pg_offer_save()` (the offer screen, its list's quick edit, the API's create) and the API's offer update.
- Form: a page save that writes its form (`pg_cf_reconcile_page_form()`, not read-only), Add Field, Edit Field and the field list's quick edit on a page form; on a product form they open its product's job.
- Bookable service, shipping method, mailing list: [[content-translation-named-rows]]; calendar event: [[content-translation-calendar-events]]; album and photo: [[content-translation-photo-gallery]]; menu item: [[content-translation-menu-items]].

## Which do not?
- Imports, duplicates, bulk edits, a product's on-sale switch and price changes through the API, products and forms changed in the Workspace, supplier feeds and design templates: their texts wait for the next save or a scan, so an import never opens thousands of jobs.

## How does Activity name such an update?
- `pg_tr_activity_scope_label()`: a product, group or offer by the catalog group's label "Products, product groups and offers", a form by "Forms", a menu by "Menus", the other four by their own group.

## Where is it tested?
- `tests/translations_settings_promise_test.php` (scopes), `tests/translations_activity_test.php` (labels).

Related: docs/memory/core/content-translation-record-save-jobs.md, docs/memory/core/content-translation-jobs-duplicates.md
