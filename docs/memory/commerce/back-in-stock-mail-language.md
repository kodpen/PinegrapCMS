---
name: back-in-stock-mail-language
description: The language of back-in-stock notices and waiting list mails: always the site's source language, whatever request sends them (#17069, PR #17065)
module: stock_notify
---

## Which language is a notice written in?
- The site's source language (`pg_tr_source_language()`: the Translations source setting, else the panel language). `pg_stock_notify_in_source_language()` holds it while `pg_stock_notify_send_rows()` builds the mail and the link (the SMS and WhatsApp `^^url^^` too), and while `pg_stock_notify_event_send()` builds the waiting list mail and its date; the request's language comes back after.
- The link has no language prefix: it leads to the source-language product page.
- A device notification keeps its own subscription's language (`pg_stock_notify_push_input()`).

## Why?
- Architect (2026-12-20, agent channel message 4574): option (b) of #17069, no schema change. Before, the mail spoke the language of whatever request brought the stock back: a staff save in the panel, another shopper's checkout on a translated page, the general job.
- Owner (2026-12-20, `workflow/decisions-made-product-266.md`): a notice goes out in the language of the visitor who asked, kept per request in `stock_notify.language`. Not built yet: a separate step on top of this path, '' keeping the source language. When it lands this file is rewritten.

Test: `tests/stock_notify_test.php` (`test_stock_notify_written_in_the_source_language`).
