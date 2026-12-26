---
name: mail-bounce-without-smtp
description: How a site that sends with PHP's mail() keeps its return path and still reads its bounces: the mailbox's plain address is the envelope sender, the signed address stands in a header
module: mail_bounces
---

## How are bounces read on a site without an SMTP server?
With `mail()` the bounce mailbox's plain address is the return path, because the mail library refuses a plus sign in the `-f` argument. The signed address of `mail-bounce-verp.md` stands in a header of the message, and the returned report is matched by it.
