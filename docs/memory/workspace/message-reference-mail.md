---
name: message-reference-mail
description: The tag of an e-mail conversation's card (<#message:N>) reads as the e-mail's subject with its sender, mailbox and time, for a reader of its channel only; how Pinegrap AI names e-mails
---

## How does the tag of an e-mail read?
- `<#message:N>` where N is the card of an e-mail conversation (`ws_mail_conversations.message_id`) is drawn with the e-mail's subject, cut to `WS_MESSAGE_REF_SUBJECT` (60) letters, and under it sender · mailbox · time. An e-mail without a subject reads "(no subject)".
- Every other message, the later mails and the files of the same conversation included, keeps "Message #N".
