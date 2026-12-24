---
name: built-in-text-settings-save
description: A settings form that draws a built-in text (SMS Messages, Type Label) and stores it empty while untouched - what the save compares with after the panel changed its language
module: lang, sms, sms_messages
---

## When is a posted text the built-in one?
- A settings form that fills a box with the software's own text stores it empty while nobody touched it, so the text goes on following the language and a later wording.
- Untouched means equal to the built-in text of the language the form was drawn in, or of the language of the request that saves. The panel's language is one setting for everybody (`panel-language-switched-hunt.md`), so a colleague may switch it while the form is open.
- The form posts the language it was drawn in (`sms_msg_language`, `ecommerce_legal_templates_language`) and the save asks `pg_built_in_text_posted()` (lang.php). A language the panel does not offer is ignored. Before #19769 the SMS save compared with its own language alone, and an untouched Turkish text was stored as the shop's own (#19380).
- Another language's built-in text put in by hand is the shop's choice and is kept.

## What happens to a built-in text already stored as the shop's own?
- It is never changed unasked: sent back as it was, it stays stored, even when it equals a built-in text.
- `pg_built_in_text_note()` says so under the box; emptying the box and saving brings the built-in text back.

## Which forms use it?
- SMS Messages (`pg_sms_message_settings_decide()`), the marketing Type Label (`pg_sms_marketing_settings_decide()`) and the checkout document templates (`pg_legal_document_template_posted()`).
- The ERP print templates have one shipped file for all languages. The consent sentence, booking widget texts, accessibility statement and chat title draw the stored text alone. None of them needs it.
- `pg_lang_wording($english, $code)` reads one text of a language without loading the language.
