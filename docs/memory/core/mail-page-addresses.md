---
name: mail-page-addresses
description: How the links and pictures of a page sent as a mail become whole addresses on a site in a subfolder, which addresses stay as written, and why a name in angle brackets stays in the plain text part
module: mail, forms, order_completion, email_campaign_create
---

## Which function makes a mail's addresses whole?
`pg_mail_page_absolute_links($body, $site, $base = null)` (`includes/fn/mail.php`), one rule for links, `img src`, CSS `background-image` and the `background` attribute. `$base` is the site's folder, `PATH` when left out.

Called by `prepare_page_for_email()` (form mails, order receipt, everything `email()` draws as HTML), the gift card mail (`includes/fn/order_completion.php`), a campaign made on the Create E-Mail Campaign screen (`pg_email_campaign_prepare_html_body()`), automatic campaigns and the flows' mails.

## What does it do with each address?
- `shop`, `./shop`, `?q=1` and an empty address: joined to the site's folder (`https://host/magaza/shop`).
- `/shop` and `../shop`: joined to the host. The software writes the folder itself (`{path}`), so `/` means the root of the domain; adding `PATH` there would write it twice.
- Any scheme (`tel:`, `sms:`, `whatsapp:`, `cid:`, `data:`), `//host`, `#anchor` and `^^field^^`: as written.
- The base tag it adds to `<head>` is the site's folder. A page with its own base tag is left alone.

## What did it look like before (#17955)?
On a site in `/magaza/` a mail's `shop` opened `https://host/shop` and its pictures were missing; on every site `tel:` became `https://host/tel:...`, because the block was copied and each copy knew other schemes.

## What does the tracking code do with an #anchor?
`pg_mail_page_tracking_codes()` leaves `#anchor` alone (a `?t=` in front of it would open the site instead of moving in the mail) and keeps the `//` of an address without a scheme.

## Why did a name in angle brackets vanish from the plain text part (#17975)?
`convert_html_to_text()` turned `&lt;` into `<` before `strip_tags()`, so `<Şişli>` in a name was taken for a tag, and `<5 m` took the rest of the line. The entities are decoded after `strip_tags()`, in one pass, so `&amp;lt;` reads `&lt;`. What it returns is text, never HTML: a caller that prints it into a page escapes it with `h()`.

## Why did a button lose its address in the plain text part (#18612)?
`convert_html_to_text()` wrote "text (address)" only for a link whose first attribute was `href`; `<a class="btn" href="…">` kept its text alone, so the receipt's "Download eBook Now" could not be opened. `href` may now stand after other attributes.

Tests: `tests/mail_page_absolute_links_test.php`, `tests/mail_html_to_text_test.php`, `tests/email_campaign_tracking_test.php`.
