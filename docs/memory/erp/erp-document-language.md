---
name: erp-document-language
description: The language an ERP document and its e-mail are written in: the account's "Document language", else the site's; an order's invoice keeps the order's; which readers and holder to ask
---

## Which language is a customer or a supplier written to in?
- The account's Document language (`erp_accounts.language`, ERP › Accounts › the card), chosen among the site's languages. Blank, or a language the site no longer serves, is the site's source language. Never the panel's language and never that of the job which sends.
- It holds for the quote, the invoice without an order, the purchase order, the payment reminder and the reconciliation letter: the e-mail and the PDF beside it speak one language.
- An invoice made from an order speaks the order's language, its PDF too, whatever the account's card says.
