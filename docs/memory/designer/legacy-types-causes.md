---
name: legacy-types-causes
description: Why a classic page looks different once its page type is a widget: the causes measured on both starting sites, pages of each, the function that makes it, an example page; faults of the move itself
module: legacy_to_designer_run, layout_convert
---

## Which causes change signed-out pages?
Pages on the English / Turkish site, the same at 1,440 and 390 px; a page can have several. Figures and method: [[legacy-types-measured]].

| Cause | Pages | Made by | Example |
|---|---|---|---|
| The sign-in address is `/user-login`, not the registration or membership entrance | 27 / 27 | `pg_sw_sign_in_url()` once the login page is converted (tried: that page put back, the address is classic again) | my-account-address |
| RSS icon under the content gone | 24 / 21 or more | printed by `get_page_content.php` after the region | shop-fullwidth |
| The page's own record layout is not read: reference code and date instead of photo and text | 6 / 6 seen | column `layout` of `form_list_view_pages`, `form_item_view_pages`; `pg_layout_convert_row()`, `pg_ltd_type_widget()` take the starter's row | staff-directory-widget |
| Calendar: a list for the month grid | 6 / 6 | the starter, `pg_ltd_type_widget()` | calendar |
| Order form: description half as wide, lighter price heading; payment schedule in Bootstrap 5 | 8 / 8 | `_pg_lc_flag_wrap()` keeps the image's column with no image; `widgets_order_form.php` | order-exam, donation |
| Shop list: a breadcrumb behind the first photos | 5 / 5 | the Catalog widget | shop-fullwidth |
| Product: "Frequently bought together" and "Item:" added, flat category menu, review block gone | 3 / 3 | the Catalog Detail widget | shop-product-sidebar |
| Tax number and Tax Office drawn where classic hides them | 2 / 0 | `pg_vat_tax_boxes_offered()` is `keep` in the map | order-billing-information |
| Opened outside its flow: an empty form for classic's message | 4 / 4 | shipping address, shipping method, set password, e-mail preferences widgets | checkout-shipping-arrival |
| No record or event in the address: 200 for 404 (7), a notice for the error page (4) | 11 / 11 | the designed pages' rule (`visitors/item-view-bare-noindex.md`) | blog-post |

- The full-width shop pages draw their products again (#21130 no longer shows).

## What changes only with content or signed in?
- Comments: the classic region prints the page's comment form and list, the widget does not: 10 / 8 record and event pages (my-support-ticket, calendar-event).
- Account profile: the devices signed in and two-step verification are gone.
- Order preview, shipping method: the items table with its picture is the widget's short list.
- Address book: fields in another order. Folder view: a heading added, no indents. Change password: a paler hint.

## What does the move itself change, without the types?
- `coming-soon`, both sites: the content of a page region gets a `<div>` around it, so the theme's rule for a last paragraph takes the space before the form (24 px).
- Turkish site, home-5, home-software, members-access and the forum lists: bare text beside an element becomes a `<span>`, and the theme's `i,span{vertical-align:middle}` makes each such line 1 px taller.
- On a phone, home-1, home-software, home-product and home-agency: a picture's `srcset` file rounds to another height, about 1 px.
- Six pages of the Turkish site: page content that shows `<system>page-name</system>` as an example, written as a tag and not as `&lt;system&gt;`. Classic leaves it as text; the moved page draws that page's region there a second time, or loses the words (photo-gallery-widget, staff-directory-widget, slider-gallery-widget). This happens in every move today; the function was not traced.
- On both sites the move does not save the page `site-search`: "A region element of the page has no region chosen."

Related: docs/memory/designer/legacy-types-measured.md, docs/memory/designer/layout-type-overview.md
