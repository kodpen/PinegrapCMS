---
name: audience-conditions-hunt
description: Bug hunt of the audience conditions on page elements (2026-12-19, #16959): what was fixed, what read clean (tokens, cache copies, editor list), what was left
module: page_audience
---

## What was fixed (#16959)?
- `pg_ret` held only the time the browser was first seen, and returning was '1' once that was 30 minutes old: a first visit longer than half an hour turned returning in the middle, so a "first visit" offer vanished and a "welcome back" line appeared while the visitor was still browsing.
- Now the cookie keeps first sight, visit start and last page (`pg_audience_returning_next()`); a page 30 minutes or more after the last one starts a new visit. A single-time value reads as a first sight 30 minutes before a new visit, as before.

## What became an issue?
- #16961: the compared text of an audience condition (device, country, UTM, experiment version) is offered for translation (`pg_sw_cond_operand_is_words()`), so a translated page compares the visitor's code with a translated word and never matches.

## What read clean?
- Token kinds and ids, the PHP and editor twin lists, value reads per token, background draws reading '' and noting nothing, "Preview as" answering before the request.
- Cache: the kinds from every span (also cut ones), country/device copies keyed alike at store and in the router (the router loads `includes/geo.php` through `waf.php`), the stub then experiment layering, `Cache-Control: private`, returning/UTM/experiment personal, member/group safe because a signed-in session is never stored or served.
- Editor list: every label through `_sdT()`, every option and value through `esc()`, the chip through `setAttribute()`.

## What was left?
- A shared component placed inside a widget's template is drawn in the widget's scope, but its audience conditions hold for each visitor: run on a site, clean (`december-studio-walks-left-untried-hunt.md`).
- A page under an experiment whose versions differ in reading country or device stores copies under keys the other version's router lookup never follows: misses, no wrong copy.
- Only drawn pages move the last page on; a visitor reading only kept copies for over half an hour reads as returning on the next drawn page.
- An experiment condition still reads the bucket after the experiment ended (`display-conditions-hunt.md`).

Related: docs/memory/designer/audience-conditions.md, docs/memory/designer/display-conditions-hunt.md
