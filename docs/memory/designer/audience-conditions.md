---
name: audience-conditions
description: Audience conditions on page elements: the __audience_* tokens, the pg_ret cookie, personal or per country/device copies in the page cache, the editor list
module: page_audience
---

## What can an element be shown by?
- A page condition ([[page-conditions]]) outside any widget, with the tokens of `includes/fn/page_audience.php`: `__audience_returning`, `__audience_country` (two capitals, `pg_geo_country_code()`), `__audience_device` (`phone`, `tablet`, `desktop` from the user agent, `pg_audience_device()`).
- Also `__audience_utm_source`, `__audience_utm_campaign` (the request's parameter, else the session's from visitor tracking), `__audience_member` (`USER_MEMBER`), `__audience_group_<id>` (the signed-in contact in `contacts_contact_groups_xref`, any source, a rule-filled group too), `__audience_experiment_<id>` (the variant key in `pg_exp`).
- Signed in is the existing `__visit_signed_in`; no second name.
- Values are read only for the tokens the page's spans name (`pg_audience_values_for()`); a page drawn for no visit (e-mail, index, SEO score) reads ''.

## How is a returning visitor told?
- `pg_ret` holds three times joined by dots: the first page drawn for the browser, the start of its current visit, its last page drawn (`pg_audience_returning_next()`); `pg_audience_returning_touch()` sends it with a page drawn for a visit. A page 30 minutes or more (`PG_AUDIENCE_VISIT_GAP`) after the last one starts a new visit; returning is '1' when the visit began after the first sight.
- Kept copies do not move the last page on: half an hour of them reads as a pause.
- An analytics cookie, sent only where the condition is in use and once analytics is allowed: `platform/cookie-returning-visitor.md`. `pg_page_cache_set_cookie_names()` leaves it out (the page stays cacheable); a cacheable answer drops it, so a browser gets it on the first page drawn for it alone.

## How may such a page be kept?
- `pg_audience_cache_rule($kinds)`: `country` and `device` vary (one file-cache copy per value); `returning`, `utm_*`, `experiment` make the answer personal (`pg_page_cache_personal('audience')`); `member` and `group` change nothing: only a signed-in visitor can be one, and no cache serves one (as `__visit_signed_in`); personal would cost every signed-out view.
- The kinds come from every span in the drawn page (`pg_audience_html_tokens()`), also those a condition around them cuts, so the key never depends on the spans one visit reached.
- Kept by country or device: a stub under the address key (empty body, meta `aud`), the page under `pg_audience_cache_key(key, kinds, values)`. With an experiment too (#6238), audience first: that key is the experiment's control key, variants under `pg_page_cache_variant_key()` of it; `pg_page_cache_follow()` (stub, copy, variant) and `pg_page_cache_store_targets()` (no stub when nothing is kept). `$out['key']` stays the address's.
- No shared cache keeps it: `Cache-Control: private, max-age=0` on a drawn answer and a file-cache hit.

## What does the editor offer?
- Bind Data's condition rows outside a widget list `SD_AUDIENCE_FACTS` after the visit facts, then one "in contact group" per `formMeta.contactGroups` (`pg_audience_group_options()`: a dynamic group is labelled "(filled by rules)") and one "version shown in experiment" per `formMeta.experiments` (`pg_audience_experiment_options()`: not ended, with variant keys as choices). Each carries `ops` (yes/no, is/is not, text); the operator list shows those plus one written before; choosing the token moves a misfit operator to its first.
- `_sdAudienceToken()` twins `pg_audience_token_kind()`. `check_bindings.php` needs nothing; `tests/experiments_audience_test.php` compares the list with `pg_audience_tokens()`.

## Tests?
- `tests/audiences_token_test.php`: the kind in that list, the group token reading every source.
- `tests/audience_returning_cookie_test.php`: when `pg_ret` is sent.
- `tests/experiments_audience_test.php`: token values, the returning visit, the cache rule, copy keys, meta, the cookie exemption, the twin list.
