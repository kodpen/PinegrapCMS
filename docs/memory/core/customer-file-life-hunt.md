---
name: customer-file-life-hunt
description: Bug hunt of a file a customer sent (2026-12-25), from upload to deletion, at every door that takes one: export names it, a chat's file opens for its two sides; what read clean, what was left
module: privacy_export, file_open
---

## What happens to a file a customer sent, at each step of its life?
- The walk: product forms, custom forms, comments and reviews, support requests, chat and WhatsApp, signatures; then reorder, renewal, quote, import, cancel, edit, merge, retention, data request, erasure (#20734).

## What was fixed?
- The personal data export gave a bare file number: a photo of a comment, a form's CV or a chat's file could not be told apart. Each now has its name, description and size.
- The export showed a support request's mails without a word on their attachments. Each mail now lists its files.
- A file sent in a chat opens for the two sides of that chat (`platform/chat-attachment-access.md`).

## How does a chat's file leave the site?
- Only `chat.php` writes `chat_messages`. What WhatsApp brings in is a Workspace file (`pg_whatsapp_media_keep()`) and follows its channel; an answer's file is uploaded to Meta as bytes (`pg_whatsapp_reply_send_media()`), never as an address.
- No transcript is mailed to a visitor. The operator's notice links the chat page, and a support request made from a chat names the file in words.

## What read clean?
- Who opens a product form's, custom form's, comment's file: tried signed out and as seven different accounts.
- Deleting a field, page, comment, form, question, order, cart line, held or saved cart: the file goes with its last holder; a copy (Reorder, duplicated page) keeps its own or the shared one.
- Erasure tried on the sandbox: rows and bytes gone. Contact merge, revisions, record import, mail drafts' and blocked mails' files, small copies of pictures.
- Returns and complaints take no file of their own.

## What was left?
- A form field deleted in the designer does not reserve and release the old file name as the other two doors do; harmless.
- A deleted product's reviews keep their photos (`designer/comments-reviews-hunt.md`).
- After a contact merge the other contact's picture stays as a library file.
- A comment's photo stays after its writer is erased, as the comment does without a name.
- Not tried: a renewal by the real job, an upload over the server's own size limit.

Related: docs/memory/commerce/product-form-uploads.md, docs/memory/designer/record-file-ownership.md, docs/memory/core/personal-data-erasure.md
