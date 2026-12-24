---
name: order-campaign-mails-language
description: The language of the automatic campaign e-mails about one order (shipped, delivered, completed, review request, abandoned cart), caller by caller
module: mail
---

## Which language does an automatic campaign e-mail about an order speak?
- The language the customer ordered in (`orders.legal_acceptance`, `pg_order_mail_lang()`), else the site's source language; never that of the member of staff, the API call or the job that caused it.

Related: docs/memory/commerce/order-mails-language.md, docs/memory/core/reader-language.md, docs/memory/core/campaign-waiting-present-text.md
