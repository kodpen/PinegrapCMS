---
name: cancellation-question-closing-button
description: The question before a cancellation closes with "Do Not Cancel" ("Vazgeç"), never "Cancel" ("İptal Et"): pgConfirm({cancels: true}), data-confirm-cancels, hand-written dialogs
---

## What does the closing button of a question before a cancellation say?
- `Do Not Cancel` = "Vazgeç", when the act itself is a cancellation (an invoice, a delivery note, an order, a campaign). `Cancel` is "İptal Et" in Turkish and stood beside "Belgeyi İptal Et": a person pressed it and believed the invoice was cancelled (#22075; the order list's own dialog had it since #5298).
- Any other question (a delete, a send, a publish) keeps `Cancel`: beside "Sil" or "Gönder" it is not read as the yes.
