---
name: assistant-everyday-words
description: Which everyday Turkish and English words bring tool groups and the rules of a kind of change to Pinegrap AI's first step, which must not match, and the fields a request starts without
---

## A request says "yazışma" and Pinegrap AI finds no e-mail conversation?
- The words of the `mail` group stand in one place, `ws_ai_mail_words()` (`includes/workspace/ai_everyday_words.php`), for the panel and for a flow's job; a job leaves out "mail" and "posta" alone, mostly a customer's address there (#22274, #22139).

## How does a kind of change bring the tool that finds its record?
- `ws_ai_change_kinds_reading()`: a kind the request starts with loads the group that finds it (`mail_state` the group mail; `redirect` report, for the addresses not found, and site). A kind `search_records` finds stands in no row. A new kind it does not find is added there. The tool a refusal names for such a kind: `ws_ai_kind_finders()` (`assistant-old-address-redirect.md`).

## A word starts the wrong kind or group?
- A stem is not looked for in the longer words that are another word: `ws_ai_other_words()` ("gönderim" is no "gönderi", "yazışma" no "yazı", "posta" no "post"). Tool groups and kinds both ask it. "gönderim tarihi" names an order (#22148).
- For kinds, a name of one or two letters (the key `ad`) must be the whole word, so "adını" and "adresine" are no advert.
- A word typed without marks counts as with them; a capital Turkish I is read as i, so a word with ı is listed with i as well ("yazişma").
- "adet" names the stock only where no kind but a product is named: "10 adet" in a quote is a quantity.

## Why did a product request start without its rules?
- They were about 9,900 characters on a full site, over the 8,300 of `WS_AI_CHANGE_KINDS_ROOM` (#22093).
- `'later' => '__sale_'` on the product's row of `ws_change_types()`: the fields whose column begins so, and the kind's `guide`, are told by name alone at the start ("More fields, told when a call names one"). The first call that names one makes no card and is answered with the whole rules, once (`ws_ai_change_kinds_gate()`).
- A shape's long words are said once in a kind; a later field says "(as <first field>)".
- Measured with every kind (2026-12-27): product 7,211 characters at the start, in Turkish 7,224.
- The step that calls for the rules by itself, a flow's job, the Site API and MCP are given every field.

## Asked for an Excel or Word file, it says it cannot make one? (#23042)
- `channel_file (post one)` left out what it makes, no word started it, and "file" ("dosya") started the kind `file`, whose formats (jpeg to pptx) the answer gave as all there is. The hint of a kind that makes something names what it makes.
- excel, xlsx, docx, workbook, spreadsheet, "çalışma kitabı", "word document" and the like start `channel_file` (a new empty one); the Word ones start `note_word` too, which posts a document with its text.
- `channel_file`, `file` and `product` together must fit the 8,300, or "add the products of this Excel file" starts without the product's rules: the guide of `channel_file` is kept short for it.

## What do the tools say of `reason`?
- `ws_ai_reason_told()`, for every proposing tool: in the language of the request, for who presses Apply, no inner id, no minor units (#22150). Words only; no code refuses a reason.

## Where are the lines that are held?
- `tests/workspace_ai_everyday_words_test.php`: everyday lines, each with the kinds and groups it starts and those it does not, read by the Turkish and the English labels; a second test holds every kind's start inside the room. A new word is added with a line there.
