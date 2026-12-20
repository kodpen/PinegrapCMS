---
name: site-complete-kits
description: Plan site-complete, SC1-SC3: the site kit taken from the templates (account, inbox, staff, blog, shop, search, error, e-mail pages, folders), when the plan adds each part, how the run builds it
---

## What does a complete template site hold?
- `includes/design_templates/hello-pinegrap.php`, folder in brackets:
- Content [public]: home, about, services, contact (widget `contact_form`, a custom form that opens a conversation in inbox).
- Blog [public]: blog, blog_post (comments); `home_posts` on home.
- Shop [public], `requires => ecommerce`: shop, product, cart, checkout, order; `cart_link` in the header; e-mail `email_order`.
- Account [public]: login, register, forgot_password, set_password, logout. [registration]: my_account, profile, change_password, email_preferences, address_book and favourites (shop), inbox, conversation, staff_directory.
- Staff [private]: staff (the staff bar), staff_entry, blog_new (`blog_form`, the form blog and blog_post bind).
- search and error [public]; e-mail pages [private]: new message, message received, reply, account welcome, password reset.
- Every template writes these again in its own `account.php` (`designer/design-templates-standard-pages.md`); no builder is shared.

## What does SC1 change?
- One builder of the kit's parts in template page format (keys, folders, widgets with config, forms, comments, e-mail pages), the trees the editor's starters so the theme gives the look. Taken from hello-pinegrap; its test compares the kit with hello's pages.

## What does SC2 change?
- The plan adds parts by rule, never by the model: the account core always (owner); the shop when the shop is on and the brief sells; blog and staff when a plan page is a blog or news; inbox with the contact page; search and error always.
- The plan screen lists them under "Pages the site needs to work", each with who may open it (everyone, members, staff). A row can be renamed, not removed. Addresses are unique against the site's pages (#17154).
- A part the site has live in another design is said on its row; the run still makes the design's own, so the design can replace the other.

## What does SC3 change?
- The run sends the kit through the template Publish path: forms made with their fields (no sample records), folders made or reused, `features` switched (commerce, forms), settings keys wired (the cart's next pages, login and my account ids, e-mail pages), the header with the login region and the cart link.
- Kit pages skip the drawing and the texts: their words are the starters', in the site's language.
- The run's last line counts them apart (#17170).
