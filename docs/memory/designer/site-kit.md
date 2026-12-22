---
name: site-kit
description: The site kit (pg_site_kit()): the pages every whole site needs, cut out of hello-pinegrap as one template-format builder; parts, trees, starters, links
module: site_kit
---

## What is the site kit?
- `pg_site_kit($parts)` (`includes/fn/site_kit.php`) returns the pages every whole site needs, in the design template format, cut from `hello-pinegrap` as it ships (`pg_site_kit_template($tpl, $parts)` is the pure half). Made for bug #17170: a "Describe it" run made only its content pages, no account, cart or checkout.
- Plan site-complete SC1 (PR adding `site_kit.php`). SC2 picks the parts in the plan (`site-plan-kit.md`); the run adds them as draft tabs through the template opening path (`site-kit-run.md`).

## Which parts are there?
- `pg_site_kit_parts()`: account (sign-in, registration, password pages, My Account, profile, e-mail preferences, the two account e-mails; header widget `login_region`), inbox (contact, inbox, conversation and their three e-mails), staff (staff, staff_entry, staff_directory), blog (blog, blog_post, blog_new, blog_category_new, email_reply), shop (shop, product, cart, checkout, order, address_book, favourites, email_order; header widget `cart_link`), search, error.
- A part brings what it needs (`pg_site_kit_resolve_parts()`): inbox, staff and shop need account; blog needs staff.

## What does a kit page hold?
- Hello's key, name, folder, title, flags (`search`, `sitemap`, `noindex`, `requires`), comments and form settings; a form's `sample_records` are left out, so the site starts empty.
- Its tree is its content in one `main`, with no header, footer, account bar or staff bar: the caller frames it in the site's own (`pg_feature_pages_framed_tree()`).
- contact and search keep only their page header and widgets: hello's sample address, topics and questions are about hello's other pages.
- One H1 a page. Cart, checkout, order, profile, e-mail preferences and address book hold a widget whose starter prints none, and hello gives them no page header: `_pg_site_kit_headed_pages()` puts hello's contact page header above the widget, the page's title as the H1 and a line under it. The other starters (sign-in, passwords, favourites, error) bring their own. Before, a run's last line named the six for "no H1" (#17507, PR #17538).
- A name the plan gives is written escaped: `<` and `&` show as typed.
- The profile, e-mail preferences and address book cards still say their name in an h4 under the header, as in the templates with a page header there.
- hello-pinegrap itself and the pages a new design's first save writes (`new-design-feature-pages.md`) have no H1 on these six.
- E-mail pages (`pg_site_kit_email_pages()`; not `email_preferences`, an account page) keep the whole mail frame and the shared `email_header` / `email_footer`.

## Which widgets keep hello's tree?
- `pg_site_kit_own_tree_kinds()`: custom_form (the fields are the form), form_list_view, form_item_view, comments (bound to the kit's forms and words), account_email (open body, `account-email-pages.md`), my_account and login_region (their links reach inbox and staff); and every widget on an e-mail page.
- Every other widget is `'starter'`: the editor's starter of its kind, so the site's theme gives the look. The test checks each such kind has a `case` in `_buildStarterTree()`.

## What happens to links to pages the kit does not make?
- Tree links go with their card (`pg_feature_pages_prune()`); a widget or form setting that is a whole `{{tab:<key>}}` for a missing page becomes '' (`pg_site_kit_config()`), e.g. My Account's `staff_page_id` without the staff part.
- `header_widgets` lists the header's widgets for the site's header to place; folders are hello's with the root named `site`.
