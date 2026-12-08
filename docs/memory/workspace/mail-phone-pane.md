---
name: mail-phone-pane
description: A WhatsApp or SMS conversation in the Incoming e-mail reading pane: the number in the head, no Add to my calendar, no Forward as e-mail; what is still open on its reply (#14289)
---

## How does the pane know a conversation is a phone one?
- A pane item carries no transport. `ws_mail_pane_open()` reads the box once (`ws_mail_box_is_phone(ws_mail_box($pane['conversation']['box_id']))`) and passes it as the last argument of `ws_personal_plan_mail_pane()` and `ws_mail_forward_pane()`.

## What does a phone conversation's pane leave off?
- "Add to my calendar" and an invitation's buttons (`calendar` false, `calendar_tools` empty), as the channel card (`ws_personal_plan_mail_offer()` refuses a phone message). Forward as e-mail, likewise.
- Symptom fixed (issue #14289, PR #PRNUM): the pane offered "Add to my calendar" under every WhatsApp/SMS message while the channel card did not.

## What does the head show for the customer?
- `ws_mail_pane_html()`: name `<address>` for e-mail; for a conversation with no address the number (`customer_phone`, shown with "+"); the name alone with neither. Before PR #PRNUM a WhatsApp head read "Ayşe Yılmaz <>".

## What is still open?
- The pane's reply area offers "Reply by e-mail" with "This conversation has no address to answer." on a WhatsApp conversation; the WhatsApp reply form is drawn by `assets/js/workspace_mail.js` (`whatsappForm()`), held by an open PR when #14289 was fixed. Seen on a sandbox with no WhatsApp account connected.

Tests: `tests/workspace_personal_plan_mail_test.php`, `tests/workspace_mail_list_test.php` (`test_workspace_mail_pane_html`), `tests/workspace_mail_forward_test.php`.
