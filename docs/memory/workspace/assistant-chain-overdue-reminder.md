---
name: assistant-chain-overdue-reminder
description: A payment reminder to one ERP account from a Workspace card (erp_account, action remind): which invoices it names, who is refused, the one-a-day limit, what stops the press
---

Files: `includes/workspace/change_erp_reminder.php`, the sender in `includes/erp/notify.php`. Tests: `tests/workspace_change_erp_reminder_test.php`, `tests/erp_overdue_mail_by_hand_test.php`.

## Which invoices does it name?
- Every sales invoice of the account past its due date, under the reminder threshold and already announced ones too: `erp_overdue_notify_candidates($now, $account_id, true)`.
- Left out is what the automatic mail leaves out, by the same functions: money the account holds (`erp/erp-money-on-account.md`), what the firm owes it (`erp/erp-own-debt-covers.md`), one put off, a paid order, a counter sale. Nothing left: refused with a sentence, never an empty mail.
- The card shows the number of invoices, the open sum of each currency and the day of the last reminder; the mail names the same documents with the same sums.

## When is it refused?
- The account's own reminder switch is off, or it has no valid address; no sender address on the site; a reminder already went to it today, by the run or by hand.
- The store's switch (`erp_overdue_notify_customer`) does not refuse: it is about what the site sends by itself. The card then says in a line that automatic reminders are off.
- Right: the one the invoice screen asks for putting a reminder off.

## Who sends it?
- Always a person's press, in a flow and a scheduled job too; `ws_change_document_is()` keeps it from "Applies".
- What the account owes is read again at the press: other documents or sums than the card showed, and nothing is sent.
- It takes the automatic run's lock (`pg_cron_claim('erp_overdue_job')`), so the two never mail side by side.
- E-mail only, through the mail queue, in the account's language. There is no way back.

## What does a channel see?
- No address and no phone of the account, on the card or in the assistant's reply (`assistant-answer-readers.md`).

## What does it do to the automatic notices?
- `erp/erp-overdue-second-notice.md`: it stands only for a notice that was due by its day.

Related: assistant-chain-overdue-reminders-many.md, assistant-chains-census-payments.md
