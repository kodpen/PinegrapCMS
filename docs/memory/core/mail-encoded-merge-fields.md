---
name: mail-encoded-merge-fields
description: A link to a mail-merge field the editor stored percent-encoded (%5E%5Ereview_url%5E%5E) in the page of a campaign, order, gift card or form e-mail: which function reads it back, and in which mails
module: mail, campaign_present_text, email_campaign_create, order_completion, form_mails, custom_form
---

## Why did a link to ^^review_url^^ open a page that does not exist (#19969)?
- The editor may store a field inside a tag percent-encoded: `href="%5E%5Ereview_url%5E%5E"`. The mail's address steps know a field only as `^^name^^`, so they took it for a relative address and wrote the site in front of it; the send never found the field again.

## Which function reads it back?
- `pg_mail_decode_merge_fields($html, $names = null)` (`includes/fn/mail.php`, PR #20014), for every mail. It runs on the drawn page before the translation, before `pg_mail_merge_address_hrefs()` and before `pg_mail_page_absolute_links()`.
- Only a whole field inside a tag, the hex digits in either case. `null` takes any name of letters, digits and `_`; other percent signs (`%20`, a lone `%5E`) and text between tags stay as written.
- A body that already holds submitted values names its fields, so nothing a visitor typed is read as another field: `pg_cf_mail_link_decode_tokens()` passes the two form link fields, `form_mails.php` passes `key_code`.

## Which mails call it?
- Automatic campaigns when they are made (`pg_auto_campaigns_write()`) and when their text is taken again (`pg_campaign_present_page_body()`), flows' mails (`ws_flow_mail_page_html()`), the gift card mail and the ordered product's mail (`order_completion.php`).
- A hand-made campaign when it is made or its HTML is saved (`pg_email_campaign_prepare_html_body()`). The preview, the test mail, the send and the web version read that stored body, so a campaign stored before keeps its encoded field.
- Form e-mails: the two link fields and `^^key_code^^`.

## What is not read back?
- A form's own fields (`^^reference_code^^`, a question's name) stored encoded in a link: `get_variable_submitted_form_data_for_content()` fills pages of the site too, not only mails.
- Mails that fill no field in their page: the order receipt, comments, membership, rewards, affiliate welcome.

Tests: `tests/mail_encoded_fields_test.php`, `tests/form_mail_links_test.php`.

Related: docs/memory/core/mail-page-addresses.md, docs/memory/ui/form-mail-link-variables.md
