---
name: assistant-chains-reminder
description: Steps CHN19 and CHN19b of the assistant chains plan: an overdue reminder by hand to one ERP account, which invoices it names, what it does to the automatic notices, its limits, the card of rows
---

## What did the step meet?
- The ERP could not send a reminder by hand: the only sender was `erp_overdue_notify_customers()` (`erp/notify.php`), inside the automatic run. The part for one account is cut out of it, and the run and the card both call it: one text, one language, one sender. No schema step.

## May one go while the store's switch is off?
- Architect (2026-12-27): yes. The store's switch "Reminder e-mail to the customer" is about what the site sends by itself; the card says in one line that automatic reminders are off.
- The account's own switch off, or no valid address, refuses. Whoever presses holds the right the invoice screen asks for putting a reminder off. In a job the card always waits for a person.

## Which invoices does the mail name?
- Every sales invoice past its due date, under the threshold and announced ones too.
- Left out is what the automatic mail leaves out, read from the same function: put off, covered by money the account holds (`erp/erp-money-on-account.md`), covered by what the firm owes the account (`erp/erp-own-debt-covers.md`), an order already paid, a counter sale. Nothing left to name: refused with a sentence.

## What of the automatic notices?
- A mail by hand writes `customer_notified_at` and swallows only a notice that was already due when it went; a later first or second notice still goes. A site where nobody sends by hand sees no difference.
- One reminder mail an account a day, whichever sent it; the card shows the last one's date. E-mail only.

## How is it cut?
- CHN19 (about 500 lines): the sender cut out, and the reminder for one account.
- CHN19b (about 350 to 450) after CHN9: the card of rows; its confirm counts the accounts and says how many are refused and why.

Related: docs/memory/plans/assistant-chains-steps-2.md, docs/memory/erp/erp-overdue-second-notice.md