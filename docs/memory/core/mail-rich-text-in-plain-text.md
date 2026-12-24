---
name: mail-rich-text-in-plain-text
description: How a text written in the rich text editor goes into a plain text e-mail with whole link addresses ({path} filled, scheme and host in front), and which callers of convert_html_to_text() were read
module: mail, editor
---

## How does a rich text go into a plain text e-mail?
- The editor stores a link to the site as `<a href="{path}contact-us">`. Before `convert_html_to_text()` the text goes through `prepare_rich_text_editor_content_for_output()` (`fn/editor.php`, fills `{path}` with `PATH`) and `prepare_page_for_email()` (`fn/forms.php`, puts scheme and host in front), so the reader gets `https://example.com/shop/contact-us`, in a subfolder too.
- Both are needed: the second alone would write `https://example.com/{path}contact-us`.

## Where does the plain text receipt do it? (PR #19673)
- `$plain_text` at the top of `get_order_receipt_in_plain_text_content()`; the receipt calls `convert_html_to_text()` nowhere else. Through it go the products' Order Receipt Page Messages, the answers of the product, shipping and billing forms (with the forms' information texts), the access sentences and the offers.
- Symptom fixed: "please contact us ({path}contact-us)" in an order's and in a renewal's receipt (#19661), and the same in a buyer's rich text form answer.
- Test: `tests/mail_rich_text_in_plain_text_test.php`.

## Which other plain text mails were read and are right?
- The plain text half of an HTML mail (`email()` in `fn/mail.php`): the body has been through `prepare_page_for_email()`, and `get_page_content()` fills each `{path}`.
- Campaigns, automatic e-mails and the gift card mail: the plain text body is typed in a plain field, not in the editor. The receipt's header and footer too.
- The reply to a form submission (`pg_form_reply_answer_text()`): it prints a link's words and leaves the address out.
- The other callers write no mail: product feeds, page titles and descriptions, out of stock words, the search index, visitor records.

## Which are wrong?
- #19676: a form's plain text mails print a rich text answer as HTML with `{path}` (`get_variable_submitted_form_data_for_content()` in `fn/content.php`), and a flow's form answer keeps `{path}` in its links (`ws_flow_form_answer_text()`).

Related: docs/memory/designer/custom-form-rich-text.md
