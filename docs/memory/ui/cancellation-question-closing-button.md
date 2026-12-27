---
name: cancellation-question-closing-button
description: The question before a cancellation closes with "Do Not Cancel" ("Vazgeç"), never "Cancel" ("İptal Et"): pgConfirm({cancels: true}), data-confirm-cancels, the Workspace's ask()
---

## What does the closing button of a question before a cancellation say?
- `Do Not Cancel` = "Vazgeç", when the act itself is a cancellation (an invoice, a delivery note, an order, a campaign). `Cancel` is "İptal Et" in Turkish and stood beside "Belgeyi İptal Et": a person pressed it and believed the invoice was cancelled (#22078; the order list's own dialog had it since #5298). Spanish and French had the same pair.
- Any other question (a delete, a send, a publish) keeps `Cancel`: beside "Sil" or "Gönder" it is not read as the yes. A dialog that closes with "Close" is fine too.

## How does a new screen ask it?
- A button with `data-confirm-content` also carries `data-confirm-cancels`, a list's bulk button too; a helper that draws several acts adds it for the cancelling one alone (`edit_erp_quote.php`).
- A script passes `pgConfirm({cancels: true})`. An explicit `cancelText` wins, a refusal still offers "Close".
- The Workspace passes its closing words: `ask(message, okLabel, true, null, { cancel: t('…') })`; a flow run says "Keep running" (also "Vazgeç").
- A key a panel script reads through `lang()` must stand in the `$translate` list of `includes/fn/output.php`, or it stays English.
- `tests/cancel_question_closing_button_test.php` names a button whose Turkish says "iptal", that asks first and lacks the mark; a label drawn through a variable it cannot see.
