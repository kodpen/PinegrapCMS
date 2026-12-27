---
name: assistant-everyday-words
description: Which everyday Turkish and English words bring tool groups and the rules of a kind of change to Pinegrap AI's first step, and which must not match
---

## A request says "yazışma" and Pinegrap AI finds no e-mail conversation?
- The words of the `mail` group stand in one place, `ws_ai_mail_words()`, for the panel and for a flow's job (#22139).

## "gönderim tarihi" was taken for a form submission?
- A name of `ws_ai_change_kinds_words()` is the beginning of a word (#22148).

## Where are the lines that are held?
- `tests/workspace_ai_everyday_words_test.php`: everyday lines, each with the kinds and tool groups it starts and those it does not.
