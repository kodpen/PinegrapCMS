---
name: email-address-refused-letter
description: A refused e-mail address names the letter at fault (dotless ı, ş, ç …) after the form's own sentence; where it is added, what is left out, the screens it does not reach
module: forms
---

## What does the visitor read?
- After the form's own sentence: "Email is invalid. Not allowed in an e-mail address: ı". Every such letter once, in the order typed.
- Symptom: `yıldız@example.com` looks right to the person who typed it, and "not valid" did not say what to change (#18519).
- The address is never changed. A capital İ is read as I by the form class before the check, so it is not named ([[address-written-differently-hunt]]).

## Where is it added?
- `liveform::mark_error()`, through `pg_email_address_error_text()` (`includes/fn/forms.php`), so a form's code only marks its own error. Only when the field's value is one address `validate_email_address()` refuses and it holds a letter outside A-Z.
- `pg_product_form_value_error()` adds it too: the designer cart (`cart_action.php`) marks an error on a field whose value the form does not hold.
- Nothing is added to an empty message, to a value with several choices, or to a field with `password` in its name: its letters must not be printed.

## Which screens are not reached?
- Those that write their own answer without the form class: the booking widget, the back-in-stock notice, the walk-in queue, Workspace and API answers, the first set-up, and the browser's own e-mail check.

Related: docs/memory/ui/single-email-address-boxes.md
