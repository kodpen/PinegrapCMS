---
name: panel-language-switched-hunt
description: Bug hunt of a team that uses the panel in two languages (2026-12-24): what a switch of the software language does to stored words, typed figures, open forms and files made before it
module: lang
---

## Can two colleagues have the panel in two languages at once?
- No. `config.software_language` is one language for the whole panel ([[software-languages]]). A team of two languages meets where one of them switches it: what the other wrote, typed, exported or left open before the switch is read after it.

## Which rule does a stored text follow?
- A word the software itself chose (a state, a reason, a default name) is stored as a code or as its English text and worded when it is read; code that asks "is it this one?" never compares a stored text with `lang()` of the running request.
- A figure or a date in a form or a file is read in the language it was written in, not in the one the panel speaks when it arrives.
