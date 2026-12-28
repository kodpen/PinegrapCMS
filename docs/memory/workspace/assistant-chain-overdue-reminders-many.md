---
name: assistant-chain-overdue-reminders-many
description: Payment reminders to many ERP accounts as one card of rows (erp_account, operation run, value remind): who is found, who is left out, what the confirm counts, limits, a run cut off
---

Files: `includes/workspace/bulk_reminders.php`, on the card of rows in `bulk_work.php`. One account alone: `assistant-chain-overdue-reminder.md`.

## How is it asked for?
- `type` `erp_account`, `action` `update`, `operation` `run`, `value` `remind`, with `scope` `all` (the site finds the accounts with an overdue sales invoice) or `ids`. No filter, no fields.
- `erp_account` is an ordinary bulk kind for fields too: the reminders are told apart by `operation` `run` alone (`ws_bulk_reminders_is()`).

## Which words bring the rules of it to a request?
- Without `erp_account` told, the reminder's rules are not in the tools, and the model made single cards or none (#22178). A reminder of what is owed is recognised by `ws_ai_change_kinds_reminds()` in `ai_change_kinds.php`: a word for reminding beside one for the invoice, the debt or who owes it, with and without Turkish marks. It puts the kind first, before the invoice and the customer.
- Not for a reminder to the person ("bana", unless "bana borcu olan"), a task, a booking, an event, a cart or an order: the list of those words is at the head of the function. "fatura" or "hatırlatma" alone starts nothing.
- An account by its name: `cariler`, `carisi`, `cari hesa…` in `ws_ai_change_kinds_words()`; never `cari` alone, which is also "current" (cari yıl).
- Two sentences lead there from the tools without the words: the description of propose_bulk_change names the reminder, and the line on `remind` says that several accounts are one call.
- The model leaves no account out on its own judgement (a name that looks like a test): the card lists it, the person unticks it.

## Who is left out, and who says so?
- Each row is checked by the single reminder's own `ws_changes_input()` when proposed and again at the press, so both leave out the same accounts for the same reasons; the mail itself is written by the same sender.
- A left-out account stands on the card under "Not proposed" with its reason, and goes to the assistant in `left_out`. With `scope` `all` an account whose invoices are put off or covered is found and stands there too; one with no overdue invoice, or whose only ones are paid counter sales, is not on the card.
- 200 accounts a card (`WS_BULK_CREATE_MAX`); how many are over it is said on the card.

## What does the press ask?
- How many accounts are written to, that a mail sent is not taken back, how many are not written to and the count of each reason in general words (`kind` of the row), as each account's own names its invoices. One row alone asks its own sentence. There is no Undo.
- Always a person: in a flow and a scheduled job the card waits. A job's apply is refused, for one row too (`ws_change_apply()`).

## What stops a second mail?
- One reminder an account a day, in any way it is sent. A newer reminder card takes the same account's row off an older waiting card, also when the number of invoices changed (`change_twins.php`).
- What an account owes changed since the card was drawn: its row fails with the sentence, the others go.
- A run cut off leaves its row `lost`; the next run settles it (`ws_bulk_reminders_settle()`) and never mails it again on a guess.

## What does a reader see?
- Title, number of invoices, sums by currency. No address and no phone, on the card, in the reply or in the decision; the decision names the accounts by their tags.

- An order's number in a reason: the asker who may see orders reads it; the row keeps the sentence without it too (`plain`), and `ws_bulk_reminders_rows_for()` gives that to a reader who may not.

## Where is it tested?
- `tests/workspace_bulk_reminders_test.php`. 200 accounts: card in 0.9 s, each run of 10 at most 0.2 s (sandbox, mail to a stand-in). PR #22120.

Related: assistant-bulk-work.md, assistant-chain-many-orders.md
