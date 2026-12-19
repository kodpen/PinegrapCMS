---
name: design-template-widget-map-standard
description: Which system widget each standard template page carries (account, inbox, staff, blog, search, comments, e-mails, error, reviews, favourites): kind, page key, starter or own tree
---

## What does this file add to the map?
- The pages every template carries ([[design-templates-standard-pages]]), by page key, with the widget kind that carries each; the feature words are in [[design-template-widget-map]]. All 56 shipped templates place these today ([[design-template-widget-census]]).
- "starter": `'tree' => 'starter'`, the look from the theme; "own tree": drawn with the template's classes, so it follows the template's look.

## Which widget is on each account page?
- `login` `login_form`, `register` `registration`, `forgot_password` `forgot_password`, `set_password` `set_password`, `logout` `logout`, `profile` `account_profile`, `change_password` `change_password`, `email_preferences` `email_preferences`, `address_book` `address_book` (shop only): all starter.
- `my_account`: `my_account` (own tree) with `account_security` and `account_invoices` (starter).
- `login_region` (own tree) in the shared account bar on every page, with the language switcher palette component (`language_switcher`).

## Which widget is on the blog, inbox and staff pages?
- `blog` `form_list_view` of the Blog Posts form, `blog_post` `form_item_view` with `comments`, `home_posts` a `form_list_view` on `home`, `blog_new` a `custom_form`: all own tree.
- `inbox` `form_list_view` and `conversation` `form_item_view` with `comments` (the contact form opens a conversation).
- `staff` and `staff_directory` `form_list_view`, `staff_entry` `custom_form`, shared `staff_bar`.
- A trade's own records (enquiries, bookings, applications) follow the same pair: `my_<records>`/`staff_<records>` a `form_list_view`, `<record>_view` a `form_item_view` with `comments`.

## Which widget is on search, error and e-mail pages?
- `search`: `search_results` (own tree); header search forms post to it, or to `shop` for products.
- `error`: `error_page` (starter).
- `email_account_welcome`, `email_password_reset`: `account_email` (own tree). A form's notify and confirm pages: `form_item_view`. `email_reply`: `comments`, the fixed System region kept beside it ([[comment-email-pages-system-region]]). `email_order`: `order_view`.

## Where do comments, ratings, reviews and favourites go?
- Comments: the `comments` widget (own tree) on any page with a `comments` array (`blog_post`, `conversation`, `<record>_view`, `product`); the `comments_recent` mode only on the forum.
- Ratings: `'rating' => true` in the page's `comments`, drawn by the same widget (`product`, or a release, tour or treatment page).
- Reviews: `google_reviews` (own tree) on `home` beside the sample testimonials, 46 templates.
- Favourites: `wishlist` (starter) on `favourites`, shop templates only (7).

Related: docs/memory/designer/design-template-widget-map.md, docs/memory/designer/design-templates-standard-pages.md, docs/memory/designer/system-widget-page-types.md
