---
name: member-required-marks
description: The red star in the labels of the designed sign-up, membership, password, profile, address book, affiliate, billing and shipping forms: which fields get it, where it is put on, when it is left out
module: widgets, widgets_account, widgets_shipping_address
---

## Which fields of the sign-up form show that they are required?
- Those the handler refuses when they are empty, whatever the design says: first name, last name, username (when the form has it), e-mail, and on the registration widget the password and its copy; on the membership widget the member number. Each gets `required` and the star. While the password is chosen after the e-mail's link its boxes are not drawn.
- `pg_member_register()` and `pg_member_activate()` decide; a field added to their `validate_required_field()` calls goes into the list the renderer passes too.
- No star: consent boxes, the password hint, Remember Me, and a field bound to a contact column. A box the designer made `required` though the server takes it empty keeps the attribute (the browser asks for it) and gets no star.
- The CAPTCHA answer carries `required` and no star, as on custom forms and the checkout.

## Where is the star put on?
- `pg_member_mark_required()` (`includes/fn/widgets.php`) on the tree as the page is drawn, so saved designs are not changed; the editor's canvas does not show it. Before (#24286, in 2026.4.10 too) the starter layouts set `required` and nothing in the label said so.
- The mark is the checkout's: `<span class="text-danger ms-1" aria-hidden="true">*</span>` after the label's words; a screen reader says it from `required`.
- A label with a `*` of its own, typed in the design or in the site's Member ID label, gets no second one. A box without a label keeps its placeholder as it is.

## Which account and address forms have it?
- Change Password (e-mail or username, current password, new password and its copy), Set Password (new password), My Profile (first and last name): `pg_member_mark_required()` in `widgets_account.php`. Before #24321 (in 2026.4.10 too) only their classic layouts showed it.
- The address book, affiliate sign-up, billing information and shipping address forms: `pg_sa_mark_required()` (`widgets_shipping_address.php`) marks first and last name, address, city, country, state and zip code, and the boxes the caller adds (address title; phone, e-mail, affiliate name and code; a billing custom field set as required).
- It runs before `_pg_sa_state_controls()` and `_pg_sa_zip_control()`, after `pg_cf_link_labels()`: the state's and the zip code's stars are always drawn and hidden where the country asks for neither, so `pg_sa_state_script()` shows them when another country is picked. A form without a country box gets neither: its handler asks for them only of a posted country.
- Account security: only the form that adds a passkey, whose name may stay empty; its password and codes are marked.
- A field added to a handler's `validate_required_field()` calls goes into the list its renderer passes.

## Which forms and boxes stay without it?
- Forms where every box is needed: sign-in, Forgot Password (classic layouts too), the code and password forms of account security. Renaming a passkey asks for nothing. E-mail preferences has one text box, the address; its classic layout has no star either.
- A choice between options: the address type and the arrival date, refused empty, have no label for the whole group, and a star beside one option would read as that option's. The address type's options and the affiliate terms box carry `required`.

## What about the built-in screens?
- The built-in registration and membership screens (no page of the type) already show the star: `backend.src.js` marks every `required` control (`ui/panel-accessible-names.md`). The classic layouts have `*` in their labels.

Related: docs/memory/designer/member-widgets-rendering.md, docs/memory/designer/member-widgets-handlers-and-forms.md, docs/memory/designer/account-widget-forms.md, docs/memory/commerce/checkout-required-by-country.md
