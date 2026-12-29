---
name: content-translation-named-rows
description: Bookable services, shipping methods and mailing lists in the site translation: their groups on the Translations screen, which rows enter, where they are drawn, which saves open a job
module: translate
---

## Which texts are these?
- The name and description of a bookable service (`booking_service`), a shipping method (`shipping_method`) and a mailing list (`contact_group`): owner types of `translation_uses`, each a group of its own on the Translations screen: "Bookable services" (`services`), "Shipping methods" (`shipping`), "Mailing Lists" (`lists`).
- `pg_tr_named_row_specs()` (`includes/translate/content.php`) holds table and condition; `pg_tr_extract_named_rows()` reads a whole type or one row. A new kind with a name and a description is one more line there, plus its group, icon and labels (`screen.php`, `context.php`, `activity.php`).

## Which rows enter?
- Only what a visitor is offered: a service that is on and has a length, a shipping method with status enabled, a contact group with "E-mail Subscription" on (open or closed type).
- One closed later loses its uses with the next save that opens an update or the next scan; its translations stay. A receipt of a method disabled since shows the source text.
- With the shop off the shipping methods are not read.

## Where are they drawn?
- The pass over the finished page (`pg_tr_render_db_texts()`) and over e-mails (`pg_tr_email()`) swaps a name or description that stands alone in its element: the booking widget, My Account's bookings, the Shipping Method widget, the Email Preferences widget.
- It does not find two texts in one line. There each is translated first with `pg_tr_data_text()`: the receipt, its plain-text e-mail, the order preview and the customer's order page, classic or designed ("name; description"), the "Delivery method" line of the legal documents (#23188), `pg_stock_pickup_describe()` (description before "Pickup at"), the Email Preferences page (`get_email_preferences.php`).
- A booking's mail and SMS carry the service's name in the language of the visitor's request (`pg_booking_message_send()`), and so does the page behind the manage link; the booking's .ics, a change by staff and a reminder keep the source.
- The staff member's own booking page (`book_with.php`) is a script's screen, which the pass never reads: it translates the service's name in its three places itself.
- `get_shipping_methods()` (`shipping.php`) translates too: the express order draws its methods from the JSON answer.

## Which saves open a job?
- `pg_tr_owner_auto_saved()`, by a signed-in user who may edit the record or an API key: Site Settings, Bookings (only services that are new or whose name, description or on/off changed: `pg_booking_settings_services_changed()`; its two booking texts: `content-translation-booking-texts.md`); `pg_shipping_method_save()` (screen, API, Workspace) and the list's quick edit; Create and Edit Contact Group, the API and the Workspace.
- Never a visitor's booking, checkout or subscription change. Design templates, imports and the installer open none.

## Why?
- Architect (2026-12-22, #17922): every text a translated page draws can be translated. These stayed in the site's own language, and the Translations screen listed none of them.

## Tests?
- `tests/translate_service_shipping_list_test.php`.

Related: docs/memory/core/content-translation-uses.md, docs/memory/core/content-translation-owner-save-jobs.md
