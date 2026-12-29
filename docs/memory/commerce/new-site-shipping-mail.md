---
name: new-site-shipping-mail
description: A new installation's enabled "Order Shipped" automatic e-mail: the starter's own row or a plain-text profile, when it is written (after a design template), how it is addressed, what an upgrade does
module: install_first_day
---

## What does a new installation get?
- One enabled `order_shipped` campaign profile for every order (`action_item_id` 0), so "Mark as shipped" tells the customer from the first day (`workflow/decisions-made-product-123.md`). An upgrade adds or enables nothing.
- `pg_install_order_shipped_choice()` (pure) on the site's order_shipped rows: `keep` when one sends already (`pg_order_shipped_mail_profile_sends()`, `includes/fn/order_ship_mark.php`), `enable` the first that would send once enabled (plain text, or an html profile whose page is still there), else `add`.
- The Turkish starter's row 9 "Kargo Yola Çıktı" (html, page 1083 `order-shipped`) is enabled when the starter site stays. The English starter has none, so it gets the plain-text profile.

## What is the added profile?
- `pg_install_order_shipped_profile($language, $from_name, $email)`: plain text, transactional, sent right after the action, in the installation's language (`lang()` with `language`). Subject "Your order ^^order_number^^ has been shipped".
- Its body has `^^order_number^^`, and `[[...||]]` lines for `^^recipient_names^^` ("For: …"), `^^tracking_numbers^^`, `^^tracking_url^^` and `^^still_to_come^^` ("This is a part of your order. Still to come: …") that drop out when empty (`shipment-mail-fields.md`, `shipment-mail-recipient-names.md`, `shipment-mail-still-to-come.md`).
- From name: `config.organization_name` (the site name typed at setup); from and reply: `config.email_address` (the settings address the installer writes into the starter's profiles). No blind copy: a copy of every shipment to the shop was judged noise.
- Written through `pg_email_campaign_profile_save()`.

## Which languages is it written in?
- Every offered language (`pg_software_language_offered()`: in the shipped list, its pack on disk); any other code gives English. The profile's name, subject and body all come from the pack.
- A language that joins the shipped list needs these nine sentences in its pack; `tests/install_first_day_test.php` reads the mail in every offered language, with and without a tracking number and for a part shipment.
- The classic sample site and the command line pass their folder's language (`en`), so their mail is English like their pages, whatever language was chosen (`platform/install-baseline-path.md`).
- Until issue #19448 was fixed only `en` and `tr` were taken: a shop installed in German, Spanish or French got an English shipping mail beside a receipt in its own language. A site installed before keeps its profile (it is the shop's own text); it is edited under My Campaign Profiles.

## When is it written?
- `pg_install_order_shipped_mail($language, $user_id)` runs in `install/index.php` after the design-template note, only for a starter site and only when no template note was written. Install step line: "Switched on the shipping e-mail".
- With a design template it runs in `includes/install_design_template.php` after `pg_idt_remove_starter()`: that takes away the starter's pages and sets the Turkish row's `page_id` to 0, so the plain-text profile is added. The answer's `mail` adds the same line to the install screen.
- When the template request never succeeds, the starter site stays and has no enabled shipping e-mail; the shipment card then shows its "Set it up" warning.
