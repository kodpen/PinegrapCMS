---
name: custom-form-quiz-gives
description: What a quiz form gives (membership, private access, contact group, offer) goes only to a submission that passed; the one pass rule, failing first, ways that never give
module: custom_form
---

## Who gets what a quiz form gives?
- Only a submission whose score reaches Quiz Pass Percentage gets the membership trial, the private folder access, the form's contact group and the offer's key code, with the start pages they set (#17885, decision in `workflow/decisions-made-product-283.md`).
- Before, the score was counted after all of them were given, so a visitor read "you did not pass the quiz" and had everything.
- `custom_form.php` counts the score right after a saved-for-later form has ended, then switches the four off for a submission that did not pass. Whatever else a form comes to give belongs after that block.

## What does everybody still get?
- The form's e-mails (`^^key_code^^` prints nothing for who did not pass), the account and the registration group of "Enable Auto-Registration", the contact written from the answers, watchers, campaigns.
- A form that is no quiz, has no pass percentage, or has no question with a correct answer (the score is then 100) gives to everyone. The page's settings say the last under Quiz Pass Percentage: "No question of this form has a correct answer yet, …" (`pg_cf_quiz_has_question()`).

## What when the form's offer is over?
- No key code is made while no offer of its code is switched on and unended (`pg_whatsapp_offer_enabled()`, the rule of WhatsApp's codes); `^^key_code^^` prints nothing and the Site Log names the offer. One that starts later is given ahead. Before #20733 the sender was mailed a code the cart refused.

## What decides that a submission passed?
- `pg_cf_quiz_passed($score, $need)`, pure: the result shown, the grants and a course lesson's press (`course_action.php`) all read it. A needed score of 0 passes everybody.

## What when somebody fails first and passes later?
- The passing submission gives everything. The same drawing sent again gives nothing (`custom-form-sent-once.md`).
- A failed try makes a contact, so an offer for "New Contacts" would refuse the passing one. `pg_cf_quiz_address_known()` leaves out a contact that only failed or unpaid submissions of this form made, told by its `create` line in `audit_log`; without that line the contact counts as known.
- The throttle of submissions per address still counts every try (`pg_cf_throttle_limits()`).
- A visitor whose first try opened an account and who comes back signed out gets no private access until they sign in: a typed address is no proof of being that account, on any form.

## Which ways of storing a submission give at all?
- With a fee, all of them give when it is paid, by the quiz rule of the send (`custom-form-fee-gives.md`).
- `custom_form.php`: the classic form and the designed widget, with steps or without (steps send one post).
- A draft its sender finishes on its record: all of it, once, to a passing score (`custom-form-finished-later.md`).
- The panel's add, edit and import screens, a draft staff complete without a fee, the Site API and MCP, and the submission an order line makes give nothing, passed or not: staff editing a record gives and takes nothing.

Tests: `tests/form_quiz_test.php`.
Related: docs/memory/designer/custom-form-quiz.md, docs/memory/commerce/course-blocks.md
