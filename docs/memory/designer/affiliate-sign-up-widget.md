---
name: affiliate-sign-up-widget
description: The Affiliate Sign Up Form widget (classic "affiliate sign up form" page type): handler and page row, controls by name, prefill, terms, confirmation, what is left out.
module: widgets_affiliate_sign_up
---

## What is it?
- Kind `affiliate_sign_up_form` (`includes/fn/widgets_affiliate_sign_up.php`), step 5e (#2508) of [[system-widget-page-types]]. It posts the classic names (`first_name`, `last_name`, `address_1`, `address_2`, `city`, `state`, `zip_code`, `country`, `phone_number`, `fax_number`, `email_address`, `affiliate_name`, `affiliate_website`, `affiliate_code`, `terms_and_conditions`, `submit`, hidden `current_page_id`, `next_page_id`) to `affiliate_sign_up_form.php`; its sign-in redirect, checks, contact update, e-mails and redirects are unchanged.

## Where are the settings?
- In the page's `affiliate_sign_up_form_pages` row: the handler asks for the terms box when the row of `current_page_id` names a terms page. A designed page gets a row at a visit (`INSERT IGNORE`), never in a background render or the Preview (`pg_preview_as_page_row_write()`). `terms_page_id`, `submit_button_label`, `next_page_id` are written only when the widget has the key; a page of 0 means "the page's own" (`pg_aff_page_row_changes()`).

## What does a visitor who is not signed in see?
- The heading, a message and a sign-in link back to the page, no form: [[affiliate-sign-up-widget-signed-out]] (#14132).

## How is the form filled?
- First visit: the contact's business address, affiliate name (else company) and website (`pg_aff_prefill()`), the site's default country. After a refused post: the liveform's values; the Messages node `affiliate_sign_up_form` prints its errors.
- Whose values: the account of the session's user id (`pg_session_user_id()`), never the session's username copy; nobody's in an e-mail body (before, the operator's own address showed there in a Preview as a signed-out visitor), the sample account's in a Preview as a signed-in one (bug hunt).
- The website box opens empty, never with the classic page's "http://" (`pg_aff_website_box()`, also on a refused post): the starter's box is `type="url"` and the browser refused to send a form holding a bare scheme ("Please enter a URL."), so an applicant without a website could not apply (bug hunt). The handler stores an empty box as no website.
- Country and state as the shipping address widget does them (`_pg_sa_state_controls()`, `pg_sa_state_script()`). The terms box is dropped without a terms page, required with one. Flags `has_terms`, `no_terms`, `is_signed_in`, `is_signed_out` (`pg_aff_flags()`); tokens `__submit_button_label`, `__terms_url`.

## What happens once the application is sent?
- A next page: the visitor goes there and its content is the e-mail they get. The handler reads it from the `affiliate_sign_up_form_pages` row of `current_page_id` (`pg_aff_handler_next_page_id()`), never from the posted `next_page_id`: the page is drawn into the e-mail without an access check, so a posted id mailed any page, a members-only one included (bug hunt, PR #4998).
- None, on a designed page (since step 5d, PR #2697; decided in #2436 answer 1b): the form posts `pg_widget_id`; `affiliate_sign_up_form.php` reads that widget's settings (`pg_member_widget_cfg()`), leaves the liveform `screen=confirm` and the notice `pg_member_confirmation_notice()` (its `confirmation_message`, else "Thank you. Your affiliate application has been sent.") and returns to `current_page_id`. The widget then keeps its design, drops its controls and draws no form (as forgot password does). The e-mail stays the classic confirmation screen. The legacy page still goes to `affiliate_sign_up_confirmation.php`.

## What is left out?
- No PHP default tree: only the JS starter. Like the classic page it does not check that the affiliate programme is on.
