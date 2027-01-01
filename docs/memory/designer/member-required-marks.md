---
name: member-required-marks
description: The red star in the labels of the designed sign-up (registration) and membership forms: which fields get it, where it is put on, when it is left out, what the built-in screens do
module: widgets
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

## What about the other screens?
- The built-in registration and membership screens (no page of the type) already show the star: `backend.src.js` marks every `required` control (`ui/panel-accessible-names.md`). The classic layouts have `*` in their labels.
- Sign-in and Forgot Password show none, on the classic layouts too: every field there is needed.
- The designed Change Password, Set Password, My Profile, address book and affiliate sign-up draw no star from `_swAcctField()`, where their classic layouts do: not changed here.

Related: docs/memory/designer/member-widgets-rendering.md, docs/memory/designer/member-widgets-handlers-and-forms.md, docs/memory/commerce/checkout-required-by-country.md
