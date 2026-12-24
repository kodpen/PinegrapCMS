---
name: outside-mails-language
description: The language of an e-mail to an affiliate, a member or a person who asked about their data: pg_outside_mail_lang(), what the software knows about them, and every email() call to an outsider
---

## Which language does an e-mail take when it is about no order?
- The person's own where the software knows it, else the site's source language; never the panel's or the job's. An order's e-mails keep `pg_order_mail_lang()` ([[reader-language]]).
