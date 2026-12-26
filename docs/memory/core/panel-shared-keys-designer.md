---
name: panel-shared-keys-designer
description: Page Design Studio labels whose English word has another sense elsewhere (State, Property, Answer by, Frequency, Scale, Points): the key with the sense in brackets and _sdT's third argument
module: designer
---

## How does a studio label say its own sense while the English stays the same?
- `_sdT('State (condition)', null, 'State')`: the first argument is the key with the sense in brackets, the third the plain word. A language without the key, and English, whose map is empty, show the plain word's text, so a bracket is never read on screen (#20911).
- It is what `if_known` is in PHP ([[panel-shared-keys-same-english]]). The first argument stays a single-quoted literal, or the server's scan (`pg_designer_i18n_keys()`) and `check_lang.php` do not see the key. The key goes into tr, de, es and fr together.
- `en.json` cannot carry it: `pg_designer_i18n_map()` sends the studio nothing in English.
- `_sdT(key, vars)` reads it as `arguments[2]` and keeps its two-parameter signature, because tests cut the function out of the source by that line. A test's own `_sdT` stub must honour it: `function _sdT(s, v, plain) { return plain || s; }`, or an editor/server twin comparison sees the bracket.

## Which studio words are split, and what do they read in Turkish?
- `State (condition)` Durum, `Property (of a style)` Özellik, `Answer by (date)` Son yanıt tarihi, `Black (colour)` Siyah, `Contact (ways to get in touch)` İletişim, `Near (when close)` Yakınken, `Parent (element)` Üst öğe.
- `Frequency (of payments)` Ödeme sıklığı: the payment widgets' parts are drawn twice, so the PHP twins (`widgets_cart.php`, `widgets_lists_cart.php`, `widgets_order_form.php`, `widgets_parts.php`) ask the same key with `if_known`.
- `Visit (to the site)`, `First visit (to the site)`, `Returning (visitor)` in Preview as; `Passes (a check)` Yeterli in the style guide.
- `Scale (size)` Ölçek, `Origin (of a transform)` Merkez, `Centre (position)` Orta, `Cover (fill the box)` Kapla, `Point (of an arrow)` Uç, `Points (which way)` Yön.
- Left on the shared word, which is right there: an address's State, a link target's Parent, the entrance animation Scale.

## What is a snapshot called in Turkish?
- "anlık görüntü" everywhere in the studio's history, never "Snapshot" (German: "Lokale Snapshots").

- Held by `tests/panel_shared_keys_test.php`: each place asks its own key, and the Turkish is the one meant.
