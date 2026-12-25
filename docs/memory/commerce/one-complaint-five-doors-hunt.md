---
name: one-complaint-five-doors-hunt
description: Bug hunt of one unhappy customer through form, e-mail, review, return and phone: the submission not naming its support request, the return without the contact; what was left
module: form_reply, returns
---

## What was fixed?
- A form with "Support Request" on gives the same message two answer boxes: Edit Submitted Form's Reply card and the request in Incoming e-mail. The request linked back to the submission, the submission did not name the request, so two colleagues could answer the customer twice. The card now shows the request, its state and its last answer, and an answer sent meanwhile holds the first "Send reply" back (`ui/submitted-form-reply-card.md`).
- The Return request screen (`view_return.php`) led to the order only. The customer's name in its Order card opens the contact for whoever may (`pg_can_open_contact()`).

## What read clean?
- On a sandbox: a return asked for by the customer, approved, received and refunded in part as store credit. The approval and refund mails go to the order's billing address, `refunded_amount` grows once, one card is written for the account.
- A reply to the shipping e-mail that comes to a support box opens a request of its own: it joins another conversation only by threading headers or the subject tag (`workspace/mail-threading.md`), and is tied to a contact only when the box's server vouched for the sender.
- By reading: a verified review keeps the buyer's words and stars and the store answers in its own field (`product-review-locked.md`); the customer value counts an order's total less its refunds, in one place (`customer-value-hunt.md`).

## What was left, and why?
- "Answered" (`pg_form_answered_sql()`) reads the submission's own thread, so an answer sent from the support request leaves the submission in "Not answered", and a reply from the card leaves the request open. Which of the two should follow the other is a product decision.
- The Workspace's customer history lists no returns, e-mail conversations or reviews (`workspace/workspace-customer-history.md`): a feature, not a fault.
