---
name: panel-shared-keys-designer
description: Page Design Studio labels whose English word has another sense elsewhere (State, Property, Answer by, Frequency, Returning, Passes): the key with the sense in brackets and _sdT's third argument
module: designer
---

## How does a studio label say its own sense while the English stays the same?
- `_sdT('State (of an element)', null, 'State')`: the first argument is the key with the sense in brackets, the third the plain word. A language without the key, and English, whose map is empty, show the plain word's text, so a bracket is never read on screen (#20911).
- It is what `if_known` is in PHP ([[panel-shared-keys-same-english]]). The first argument stays a single-quoted literal, or the server's scan (`pg_designer_i18n_keys()`) and `check_lang.php` do not see the key. The key goes into tr, de, es and fr together.
- `en.json` cannot carry it: `pg_designer_i18n_map()` sends the studio nothing in English.
