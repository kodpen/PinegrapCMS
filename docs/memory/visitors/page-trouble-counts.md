---
name: page-trouble-counts
description: Three counts beside Clicks and scrolling (SK18a): rage clicks, dead clicks, forms left; what counts, what cannot, whose words are kept, the bounds
module: page_trouble
---

## What is counted?
- Owner (2026-12-27): in today's click table, three new kinds of row, no new table. `page_click_daily.kind` takes `rage`, `dead`, `left` (11.0.448; the table's own step holds them too).
- `rage`: three clicks on one element within a second. `dead`: a click on something that is no link, button or field and that changed nothing within a second. `left`: a form left after a field was filled, by the last field filled: its label, never its value.
- `role` says what the element is: link, button, `image` (address and alt), `title` (a heading), `text`, `field` (its form's address in `url`). A dead link or button is one an empty layer over it took the click of.
- Each element once a page view and kind, so its share of the views never passes 1.

## How does it travel?
- The part `ct` of the clicks' request: `{d, r, x, f}` (rage, dead, forms left). `pg_page_clicks_beacon()` asks its own gate and the page's signature first, then `pg_page_trouble_record()` (`includes/fn/page_trouble.php`, loaded only there and by the three readers). `c` is unchanged, and counts whatever `ct` holds.
- A form left is known only at `pagehide`. When the clicks went out before that (another tab looked at), it goes alone: `cp`, `cs`, `ct`, no second view.

## Which bounds hold?
- All of `page-clicks.md` and `page-clicks-scope.md`: the switch, a refusal of statistics, crawlers, signed-in people, 30 requests a minute an address, 20 elements a request over the three lists, 8 KB, 400 days.
- 100 rows a page and day of their own beside the clicks' 200, so a long tail of dead clicks never pushes a link out. Past it a known element counts on, a new one is dropped.

## Whose words are kept?
- A heading's or a text's words may name a person (a receipt, a cart). `pg_page_trouble_words()` allows them only where no part of the page was drawn for this visitor (`pg_page_cache_personal_reasons()`, less the marks that tell nothing, as `captcha`) and never on order, account and confirmation page types. Without them both count by their page part.
- A plain text gives its words only when it looks like a link (pointer or underline).

## What does a dead click leave out?
- Labels, `summary`, fields, players, canvas, custom elements, maps, `onclick`, a jQuery handler (also one handed down from the document), widget roles, `data-bs-toggle`, a click within 300 ms of a scroll or of leaving a field, an empty place.
- Any change of the page within the second is an answer; an attribute written with the value it had is none (a menu wrote `aria-expanded="false"` at every tap).
- Text selected by dragging or keyboard, or before the first click. A mouse's second click selects a word, the third a paragraph: the first stays dead, on a heading as on a text (#22363). Three are `rage` only where the text looks like a link; else the visitor may be copying it.

## What can still be counted wrongly?
- Dead: a handler added with `addEventListener()` that changes nothing in the page (a sound, a request answered later than a second, an animation without a style change). A double click to copy a word. Not counted though dead: a page that moves all the time (a countdown).
- Rage: a button meant to be clicked fast, such as a plus with no field beside it (`.pg-qty-stepper`, `[data-bs-slide]` are left out). Not counted: three mouse clicks on a text unlike a link (dead).
- Left: a form a script sends without `submit` or `form.submit()`. Only forms with method post count, so a search or filter never does.

## Where is it shown?
- The Visitors section (`ui/visitors-clicks-section.md`), the Studio's layer (`page-clicks-designer-layer.md`), `GET /reports/page-clicks` (`trouble`).
- `tests/page_trouble_test.php`; a real mouse: `node tests/js/page_trouble_clicks.js`. A browser test on a site needs `--user-agent=`: the request sent as the page goes carries the headless name, refused as a crawler.
