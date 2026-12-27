---
name: widget-account-load
description: How the account, affiliate sign-up and booking widgets' files are loaded since functions.php no longer names them: who calls pg_widget_load(), where the functions others ask went, what it saved
module: widgets_account, widgets_affiliate_sign_up, widgets_booking
---

## Who loads the account widgets' files?
- `pg_widget_load()` (`includes/fn/widget_load.php`), three families of one file each: `account`, `affiliate_sign_up`, `booking`. The caller names the family before the first line that names one of its functions, inside the function that needs it.
- Outside a drawn widget, `account`: the sign-in and account entry scripts (`signin.php`, `set_password.php`, `forgot_password.php`, `change_password.php`, `account_security.php`, `my_account_profile.php`, `email_preferences.php`, `update_address_book.php`), `edit_user.php`, `designer_screen.php`, `api/resources/customers.php`, `storefront_customer.php`, `fn/auth.php`, `address_book.php`, `member_profile.php`, `email_confirmation.php`, `password_reset_request.php`, `membership_activation.php`.
- `booking`: `book_with.php`, `booking_manage.php`, `booking_slots.php`, `workspace_meeting_link.php`, `workspace/api_meeting_link.php`, `settings/bookings.save.php`, `fn/bookings.php`, `fn/booking_*.php`.
- The cart and checkout widgets (cart, express order, order form, shipping, billing information) load `account` where they ask it, so such a page brings the file back.
- `widgets_lists_order.php` (My Orders, the order's page) belongs to the core and is still in `functions.php`.

## Where did the functions many files ask go?
- `widget_helpers.php`, 13: `pg_sw_page_type_widgets()`, `pg_sw_page_type_widget_url()`, `pg_sw_pages_without()`, `pg_sw_page_is_visual()`, `pg_sw_header_menu_z_index()`, `_pg_sw_preferred_style_ids()`, `_pg_sw_order_receipt_email_page_ids()`, `_pg_acct_page_url()`, `_pg_acct_signed_in()`, `_pg_member_session_signed_in()`, `_pg_acct_software_path()`, `_pg_acct_url_without()`, `pg_aff_link_arrival()`.
- `widgets_lists.php`: `pg_sw_list_security_sources()`.
- `file_sign_in.php` needs only the helpers now: a private file's sign-in redirect does not read the account file.

## What did it save?
Measured 2026-12-27 (#21957), MB without OPcache. The bare loads at CI's path, before → after:

| Load | 7.1 | 8.6 |
|---|---|---|
| visitor's page | 77.1 → 76.1 | 72.4 → 71.5 |
| panel screen | 82.2 → 81.2 | 79.5 → 78.6 |
| general job, nothing due | 82.9 → 82.0 | 80.3 → 79.4 |
| Site API call | 134.9 → 133.9 | 127.9 → 127.0 |

A visitor's whole request on a sandbox, memory in use at its end:

| Page | 7.1 | 8.6 |
|---|---|---|
| no account widget | 81.3 → 80.3 | 77.8 → 76.9 |
| membership | 83.5 → 82.6 | 80.1 → 79.3 |
| sign-in, account e-mail | 81.6 → 81.3 | 78.0 → 77.7 |
| all 14 widgets on one page | 84.6 → 84.6 | 81.0 → 81.0 |

- On 8.6 the peak of a small page can read up to 0.4 MB higher (77.8 → 78.2) while the memory in use falls: one of PHP's own tables grows later in the request. Compare the memory in use too.

## How is it proved?
- `tests/widget_load_test.php` draws every kind of the families in a request that loads what `functions.php` does; `tests/functions_manifest_load_test.php` names a caller without a load.
- On a sandbox, on both codes: sign in, sign up, forgotten and changed password, addresses, a return, an affiliate's sign up, an appointment taken and cancelled: the same pages, rows and e-mails.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md
