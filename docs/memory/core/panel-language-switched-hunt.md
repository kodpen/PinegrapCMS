---
name: panel-language-switched-hunt
description: Bug hunt of a team that uses the panel in two languages (2026-12-24): what a switch of the software language does to stored words, typed figures, open forms and files made before it
module: lang, legal_documents, prototype_review_mails, collection_pages
---

## Can two colleagues have the panel in two languages at once?
- No. `config.software_language` is one language for the whole panel ([[software-languages]]). A team of two languages meets where one of them switches it: what the other wrote, typed, exported or left open before the switch is read after it.

## Which rule does a stored text follow?
- A word the software itself chose (a state, a reason, a default name) is stored as a code or as its English text and worded when it is read; code that asks "is it this one?" never compares a stored text with `lang()` of the running request.
- A figure or a date in a form or a file is read in the language it was written in, not in the one the panel speaks when it arrives.
- `pg_lang_wordings('English text')` (`fn/lang.php`) lists the English text and its wording in every offered language: a stored word is looked for in that list. It reads one line of each language's shard, about 1 ms; the full maps of all languages would take 60 MB.

## Which faults did the hunt fix (#19351)?
- Settings > Privacy: with the panel switched while the form was open, an untouched distance contract or pre-information template was stored as the shop's own text and stayed in the old language. The form posts the language it was drawn in (`pg_legal_document_template_posted()`).
- The mail asking somebody outside the team for an approval, the prototype approver's answer mail and the "Answer by" reminder went out in the panel's language; they are built inside `pg_site_lang()`.
- Firewall log: anonymous rows stored under another language's word for "UNKNOWN" counted as a signed-in user's activity.
- Counter sale: after a switch a second "Retail customer" account was opened.
- Workspace: a request to Claude that waits for the daily allowance lost that reason.
- Expenses: the warning about a repeat's inactive till was shown twice, once in the old language.
- Collections: a second "Content collections" folder was made.

## What was read clean?
- Money boxes left open across a switch, import and export headings and status words, the "myself" recipient, ERP bell notices (kept as keys), the KVKK consent sentence, the Drafts folder (kept by id).
- Site log lines are stored on purpose in the language of the moment they were written.
- Mails a visitor asks for (password reset, passkey, subscription, SMS code) follow the visitor's request; the survey test mail goes to the member who sends it.

## What is left?
- The SMS settings keep an untouched built-in text as the shop's own after a switch (#19380); the affiliate welcome and the answer to a personal data request go out in the panel's language (#19381); the prototype verdict receipt and "Send a new link" follow the site's ([[guest-page-language]]).
- Any other reason kept as a sentence (`erp_expense_recurrences.last_error`, `config.ws_claude_error`) is shown in the language it was written in until the next run writes it again.
