---
name: mail-phone-pane
description: A WhatsApp or SMS conversation in the Incoming e-mail reading pane: the number in the head, no Add to my calendar, no Forward as e-mail, and its Reply by WhatsApp or SMS
---

## How does the pane know a conversation is a phone one?
- A pane item carries no transport. `ws_mail_pane_open()` reads the box once (`ws_mail_box_is_phone(ws_mail_box($pane['conversation']['box_id']))`) and passes it as the last argument of `ws_personal_plan_mail_pane()` and `ws_mail_forward_pane()`.

## What does a phone conversation's pane leave off?
- "Add to my calendar" and an invitation's buttons (`calendar` false, `calendar_tools` empty), as the channel card (`ws_personal_plan_mail_offer()` refuses a phone message). Forward as e-mail, likewise.
- Symptom fixed (issue #14289, PR #14366): the pane offered "Add to my calendar" under every WhatsApp/SMS message while the channel card did not.

## What does the head show for the customer?
- `ws_mail_pane_html()`: name `<address>` for e-mail; for a conversation with no address the number (`customer_phone`, shown with "+"); the name alone with neither. Before PR #14366 a WhatsApp head read "Ayşe Yılmaz <>".

- With no subject the heading is the customer's name, else their number, as on the list's row; "(no subject)" is an e-mail's.

## How is it answered from the pane?
- `ws_mail_pane_phone_reply()` gives `phone` (whatsapp | sms | none) and `phone_window` (the seconds left) by the card's rules; `phoneAnswer()` in `workspace_mail.js` draws Reply by WhatsApp or Reply by SMS and opens the card's form, and says so once the 24 hours or 7 days passed. No Reply by e-mail, no Reply to all.
- Symptom fixed (PR #17764): the pane offered only a disabled Reply by e-mail, "This conversation has no address to answer."
- With the Workspace off Reply by SMS is drawn as with it on: its two actions are in `ws_mail_actions_without_workspace()` (#17773).

Tests: `tests/workspace_personal_plan_mail_test.php`, `tests/workspace_mail_list_test.php` (`test_workspace_mail_pane_html`, `test_workspace_mail_pane_phone_conversation`), `tests/workspace_mail_forward_test.php`.
