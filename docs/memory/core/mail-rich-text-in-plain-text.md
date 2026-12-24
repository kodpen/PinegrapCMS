---
name: mail-rich-text-in-plain-text
description: How a text written in the rich text editor goes into a plain text e-mail with whole link addresses ({path} filled, scheme and host in front), and which callers of convert_html_to_text() were read
module: mail, editor
---

## How does a rich text go into a plain text e-mail?
- The editor stores a link to the site as `<a href="{path}contact-us">`. Before `convert_html_to_text()` the text goes through `prepare_rich_text_editor_content_for_output()` (`fn/editor.php`, fills `{path}` with `PATH`) and `prepare_page_for_email()` (`fn/forms.php`, puts scheme and host in front), so the reader gets `https://example.com/shop/contact-us`, in a subfolder too.
- Both are needed: the second alone would write `https://example.com/{path}contact-us`.
