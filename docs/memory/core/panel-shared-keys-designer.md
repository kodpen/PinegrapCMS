---
name: panel-shared-keys-designer
description: Page Design Studio and ready-made section labels whose English word has another sense elsewhere (State, Scale, Points, Range, Room): a key with the sense in brackets, _sdT's third argument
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
- `Classes (CSS)`, `Start (the tour)` (#23508).
- Left on the shared word, which is right there: an address's State, a link target's Parent, the entrance animation Scale.

## Which words of the ready-made sections are split?
- A section file (`style_designer_blocks_<name>.js`) asks its key the same way. Read by the visitor: `Range (of a car)` Menzil, `From (a place)` Nereli, `From (a starting price)` Başlangıç fiyatı, `Clear (sky)` Açık, `Available (work for sale)` Satışta, `Sold (work)` Satıldı, `7 years (of age)` 7 yaş.
- Layer names: `Wrap (for a gift)`, `Release (of a record)`, `Shows (concerts)`, `Tour Links (of a band)`, `Room (to stay in)`, `View (from a room)`, `Work (of art)`, `Availability (of a work)`, `Rule (a drawn line)`, `Chart (of ages)`, `Points (in a list)`, `Pin (on a picture)`, `Number (in a list)`, `Condition (new or used)`.
- And `Scale (to compare on)`, `Legend (of signs)`, `Size Card (of a ring)`, `Sizes Row (of rings)`, `Show Facts (of a dome show)`, `Object Card (in the sky)`, `Object Facts (in the sky)`, `About Link (what it is)`.
- `Scale (size)` is not the comfort scale's word: German reads Skalierung there, a scale to compare on is Skala.
- A section already on a page keeps its words: the text is written into the page when the section is put there (#21270).

## What is a snapshot called in Turkish?
- "anlık görüntü" everywhere in the studio's history, never "Snapshot" (German: "Lokale Snapshots").

- Held by `tests/panel_shared_keys_test.php`: each place asks its own key, and the Turkish is the one meant.
