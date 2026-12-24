---
name: mail-encoded-merge-fields
description: A link to a mail-merge field the editor stored percent-encoded (%5E%5Ereview_url%5E%5E) in the page of a campaign, order, gift card or form e-mail: which function reads it back, and in which mails
module: mail, campaign_present_text, email_campaign_create, order_completion, custom_form
---

## Why did a link to ^^review_url^^ open a page that does not exist (#19969)?
- The editor may store a field inside a tag percent-encoded: `href="%5E%5Ereview_url%5E%5E"`. The mail's address steps know a field only as `^^name^^`, so they took it for a relative address and wrote the site in front of it; the send never found the field again.
