---
name: design-template-bikeshop-account
description: Bike Shop template's account part (pinegrap-bikeshop/account.php): sign-in, My Account, settings, staff and account e-mail pages, the widget each places, the forms and where the assembly takes it
---

## What does account.php hold?
- The last part of `includes/design_templates/pinegrap-bikeshop/`, included after `standard.php`; returns `array('pages' => $account_pages, 'widgets' => $account_widgets)`. Test: `tests/design_template_bikeshop_account_test.php`.
- Pages in order: `login`, `register`, `forgot_password`, `set_password`, `logout` (folder public); `my_account`, `profile`, `change_password`, `email_preferences`, `address_book` (registration; only `address_book` carries `requires => ecommerce`); `staff`, `staff_directory`, `staff_entry`, `blog_new` (private, under `staff_bar`); `email_account_welcome`, `email_password_reset` (`$mail_settings`).
- Page names use the existing slug keys `login`, `logout`: the Turkish of `sign-in` is not an address.

## Which widget does each page place?
- Starter (`'tree' => 'starter'`, the look from the theme): `login` `login_form`, `register` `registration`, `forgot_password`, `set_password`, `logout`, `profile` `account_profile`, `change_password`, `email_preferences`, `address_book`; on `my_account` also `account_security` and `account_invoices`.
- Own tree: `my_account` (greeting, "Your bike" cards to `my_services`, `my_fits`, `inbox`, "Your account" cards bound to `__profile_url` and the other account links, `__staff_url` under `is_staff`, sections `bookings` and `order_history` under `has_bookings` / `has_orders`).
- Own tree: `login_region` (page `''`, placed by `$account_bar_tree` in cards.php): Log In / Sign Up under `is_signed_out`; under `is_signed_in` a `button` dropdown toggle with `__user_initials` and `__user_first_name`, then My Account, My Service Requests, My Fit Requests, Inbox, Staff Area (`is_staff`), Log Out.
- `staff`: two `form_list_view` widgets, `staff_newest_services` and `staff_newest_fits` (five newest, the staff rows `$service_row(true)` / `$fit_row(true)` of requests.php), then boxes to the directory, `blog_new` and `ride_new`.
- `staff_directory`: `staff_directory_list` (`form_list_view` of the staff form, search over name, role, area, email); `staff_entry`: `staff_entry_form` (`custom_form`); `blog_new`: `blog_form` (`custom_form`).
- `email_account_welcome` / `email_password_reset`: `account_welcome_email` / `password_reset_email` (`account_email`, own tree; the reset button bound to `__set_password_url`, the welcome's to `__my_account_url`).

## How are the pages laid out?
- Sign-in pages: no page header; the widget sits straight in the steel `pbs-workbench pbs-sign-in` section, its starter drawing the column and h1 card (`.pbs-sign-in .card`: square, orange top edge); `login` and `register` add the "What your account keeps" aside under it.
- Before #17178 a template column around it nested the starter's: the form about 100 px wide (#17158).
- Settings pages: `$page_header` (the h1) with "Back to My Account", the starter widget in the reading column (their starters title in h4).

## What are the forms?
- `staff_entry`: form "Staff Directory", `collection => 1`, fields name, role, area (`$staff_areas`), phone, email, bio, photo (image, folder `public`); sample records from `$people`.
- `blog_new`: form "News", `collection => 1`, fields title, summary, content, cover_image (image, `share_image_field`); four `$sample_posts`, none dated. These are the fields `blog_post`, `blog_list` and `home_posts` of standard.php bind.

## Where does the assembly take it?
- `pinegrap-bikeshop.php` includes `account.php` last and merges its pages and widgets; the folders `public`, `registration`, `private` are declared there. `staff_entry` presets `schema_type` ItemPage; the template's shared lists: [[design-template-bikeshop]].

Related: docs/memory/designer/design-template-bikeshop.md, docs/memory/designer/design-template-widget-map-standard.md, docs/memory/designer/design-template-account-words.md
