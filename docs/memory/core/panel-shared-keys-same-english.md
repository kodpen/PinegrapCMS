---
name: panel-shared-keys-same-english
description: One English word in two senses, unchanged on screen: a key with the sense in brackets, else the plain word (Events of an integration, a buyer's Purchase, the Answer and Link buttons)
module: ad_conversions_log
---

## Why does the Events card of a connection not say lang('Events')?
- `Events` is the calendar's word: Etkinlikler, Veranstaltungen. What an integration is told about or sends is a technical event: "olay", "Ereignis" (#20163, #20186).
- The key `Events (technical)` is read by the Events card of the accounting and the advertising services and by the events of a GitHub repository link. The Events tab of Application Access and its sample on Design examples mean the same and take this key too when their lines are next changed; they still read `Events`.

## How is a second sense written when the English word stays the same?
- `(lang(array('string' => 'Events (technical)', 'if_known' => true)) ?? lang('Events'))`: `if_known` answers null in English and in a pack without the key, so the bracket is never shown. `check_lang.php` sees both keys. The key is added to tr, de, es and fr together, or a pack without it keeps the wrong word.
- The first of its kind is `May (short month name)`. When a longer English label reads as well, use a longer key instead ([[panel-shared-keys]]).

## Which other words are split so (#20186)?
- `Purchase (by a customer)` (Satın alma, Kauf) in the advertising events, through `pg_ad_conversion_log_event_label('purchase')`; `Purchase` is the ERP's invoice direction (Alış, Einkauf).
- `Answer (button)` (Yanıtla, Antworten) sends an answer: a marketplace question, a channel's check-in; `Answer` is the text. `Link (button)` (Bağla, Verknüpfen) ties a repository to a channel; `Link` is the noun.
- `Offer (to a customer)` (Angebot) is the task of the new customer channel template; `Offer` is the shop's promotion (Aktion).

- A queue's `Desk`, a volunteer's `Hours`, `Classes` of CSS: [[wording-read-on-screens]].
- `Started (a review)` (Başlandı, Begonnen) is a reviewer's state on My reviews, in a programme's Report and its Excel; `Started` heads a starting date (Başlangıç) and is a subscription's or a translation's word (#21309).

## Which words took a key that was there?
- A period or hours: `Start` / `End`, never `From` / `To`, the sender and recipient of a message (Kimden, Kime). Money: `Profit margin`; `Margin` is the CSS space (Dış Boşluk). An experiment: `Conversion rate`; `Rate` is a tax or price rate (Satz).

## Which wordings changed alone?
- The advertising settings said "etkinlik" for a sent event, their log "olay"; all say "olay" now. A tab of Meta's or TikTok's own screen is quoted as "Test events". `Key events` keeps "Önemli etkinlikler", Google Analytics' own name.

- Held by `tests/technical_events_word_test.php`, which reads the call sites and every sentence with "event" on the integration screens.
- The Page Design Studio's labels do the same with `_sdT`'s third argument: [[panel-shared-keys-designer]].
