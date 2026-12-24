---
name: translation-plain-text-mails
description: Plain-text e-mail texts in the site translation: the sender's copy of a form and the header and footer of an order receipt (#19172), and which plain-text mails stay in the site's language
module: form_mails, order_completion
---

## Which plain-text e-mails are translated?
- The sender's copy of a custom form (`submitter_email_body`) and the Header and Footer of a plain-text order receipt (`order_receipt_email_header`, `order_receipt_email_footer`), in the language their subject uses, before the merge fields are filled in.

Related: docs/memory/designer/custom-form-mails.md, docs/memory/core/content-translation-overview.md
