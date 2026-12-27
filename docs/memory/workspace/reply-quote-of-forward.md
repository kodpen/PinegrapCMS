---
name: reply-quote-of-forward
description: What a reply quotes of a message forwarded without words: the first card that says something, one text written by the server (quote on a forward's card, forward.php) and read by quoteText()
---

## What does a reply to a forward without words quote?
- What was forwarded: the first copy that says something, by its words cut to 90 characters, else its file's name ("Voice message" for a recording). The bar over the writing box, the quote above the answer and each further quote of an answer to several say the same text.
- A forward with words of its own is quoted by those words, a message with a file alone by the file's name.
- Symptom fixed (#17840): the sender's name with nothing after it.

## Where is the text made?
- On the server alone: `ws_message_forwards_map()` puts `quote` on every card (`ws_forward_quote_line()`, then `ws_forward_quote_text()`). `quoteText()` in workspace.js reads it; `ws_message_quotes_map()` asks the same map for the quoted messages that say nothing themselves (`ws_forward_quote_cards()`).
- So the script never builds it again from the card's HTML: a list or a table reads differently there.

## Why does the quote tell a reader no more than the card?
- It is made for the reader, with the tags resolved by their rights. A tag reads as the label the card draws: a message pointed at is its number, without the words `ws_plain_text()` would add. A guest's words come from `ws_guest_render()`, which names a record by its kind alone.
- A deleted forward has no copies and is quoted with nothing.

## Which other previews read a message's body alone?
- Not changed by this fix, empty for a forward without words: the read receipts waiting (acks.php), the pinned message's line (pins.php), bell rows and banners (`ws_voice_excerpt()`), the direct messages list (api_direct.php), a message tag's plain words and popup line (message_refs.php), the home page's lines (home.php).
- A discussion started from one is titled "Discussion" (`ws_thread_start()`), and message search (`ws_message_search()`) reads bodies alone, so forwarded words are not found. An assistant reads them: `workspace-forward-assistants.md`.

Tests: `tests/workspace_forward_quote_test.php`.

Related: docs/memory/workspace/workspace-api-forward.md, docs/memory/workspace/reply-box-channel.md
