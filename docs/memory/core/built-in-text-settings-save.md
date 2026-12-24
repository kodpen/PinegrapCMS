---
name: built-in-text-settings-save
description: A settings form that draws a built-in text (SMS Messages, Type Label) and stores it empty while untouched - what the save compares with after the panel changed its language
module: lang, sms, sms_messages
---

## When is a posted text the built-in one?
- A settings form that fills a box with the software's own text stores it empty while nobody touched it, so the text goes on following the language and a later wording.
- Untouched means equal to the built-in text of the language the form was drawn in, or of the language of the request that saves. The panel's language is one setting for everybody (`panel-language-switched-hunt.md`), so a colleague may switch it while the form is open.
- The form posts the language it was drawn in. Before #19380 the save compared with its own language alone, and an untouched Turkish text was stored as the shop's own.
- Another language's built-in text typed by hand is the shop's choice and is kept.
