---
name: waf-event-attributes
description: Which browser events the rule xss-handler knows (waf_event_attributes()): every one, by name or by an open family, never "on" plus any letters; how to add one
---

## What was the symptom?
- `xss-handler` named seventeen events, so a value with `onpointerdown`, `onkeydown`, `ontimeupdate` or `ontouchstart` in a tag was not counted by it (#17724).

## What does it know now?
- `waf_event_attributes()` (`waf.php`): every event attribute of Chromium's elements, document and window, and those of Firefox, Safari and older browsers. Both halves of the rule use it: inside a tag any value, outside one a value that is code.
- Open families, for names no word begins with: `onmouse…`, `onkey…`, `onpointer…`, `ontouch…`, `onwebkit…` and the like. The rest are named one by one: "on" plus any letters would refuse "online =", "only =" or the Turkish "onay =" after a "<".

## How is an event added?
- To the list in `waf_event_attributes()` and to `test_waf_rules_corpus_every_browser_event()` in `tests/waf_rules_corpus_test.php`. A browser's own list: the `on…` property names of its element prototypes, `document` and `window`.

## How was it compared?
- Old and new rules over 7,854 values: nothing only the old one catches, no everyday word beginning with "on" hit.

Related: docs/memory/waf/waf-signature-honest-corpus.md, docs/memory/waf/waf-signed-form.md
