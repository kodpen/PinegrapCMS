---
name: security-scan-stored-content
description: Security Scan stored content: script, hidden frame or redirect from an unknown host in pages, regions, styles, settings; known hosts; the resumable pass
module: security_scan_content
---

## Which rules does it run?
- `content_script_host` (high): a `<script src>`, an external script of a design's asset list, or an address ending in `.js` given to `.src =` or `setAttribute('src', …)` in script code, on an unknown host.
- `content_iframe_hidden` (high): an `<iframe>` on an unknown host that is hidden: the `hidden` attribute, width or height 0 or 1, `display:none`, `visibility:hidden`, `opacity:0`, `left`/`top` of -100 or less. A visible map or video frame is no finding.
- `content_redirect` (critical): a `<meta http-equiv="refresh">` address (with or without `url=`), or `location =`, `location.href =`, `location.replace()` / `.assign()` in script code, to an unknown host.
- Script code is the bodies of `<script>` elements, the handlers that run by themselves (`onload`, `onerror`, `onpageshow`, `onfocus`, `ontoggle`, the animation and transition ends) and, in a design's asset list, its inline entries. A link, an `onclick` or another handler a visitor sets off is never a finding.
- A field with no markup (custom JavaScript) is read whole; markup is a tag name followed by a space, `/` or `>`, a closing tag or `<!`, so `i<n;` is code. How text, tags and addresses are read: `security-scan-content-reading.md`. A design's asset list (`page_custom_js`, `style_custom_js` as JSON) is read as the page prints it: `external-js` addresses as script sources, `js` and module code as code, `json` entries, sentinels and turned-off entries skipped.

## Which host is known?
- The site's `HOSTNAME_SETTING` (and without `www.`), every host source of `waf_csp_policy()` (the software's CDNs, payment and CAPTCHA services, the operator's own policy) and `pg_security_content_builtin_hosts()` (Google, YouTube, Vimeo, social networks, the common CDNs, Clarity, Hotjar, Yandex Metrica). A host covers its subdomains, never its parent.
- A third party the operator added on purpose: Ignore on the finding, or the host in the Security settings' CSP policy.
- A new host appearing in an ignored record opens it again: the detail (its hosts and fields) changed (`security-scan-findings.md`).

## What does it read?
- `pg_security_content_sources()`: `page` (`page_custom_js`, `page_meta_tags`), `pregion_content`, `cregion_content`, `dregion_code`, `style` (`style_head`, `style_code`, `style_custom_js`), and `config.social_networking_code` as `config:1`. A field a migration added is read only when `pg_schema_has()` finds it. Edit screens per type: `data/content-tables.md`.
- Place `<type>:<id>`; detail `host (field, field), host2 (field)`, hosts sorted.
- Quarantine means nothing for a record: the section offers Ignore only for these kinds.

## How does the scan runner call it?
- `pg_security_content_pass($cursor, $deadline, $now)`: reads batches of 50 per source until the `microtime(true)` deadline, writes each sighting through `pg_security_finding_merge()`, returns `cursor`, `done`, `found`, `read`. The runner stores the cursor and gives it back next tick; null starts a new pass, a broken cursor too (`pg_security_content_cursor()`).
- When the last source is read the pass is done and `pg_security_content_close($started, $unread)` moves this pass's kinds not seen since it started: open and ignored to gone, quarantined and gone stay. A source whose query failed is named in the cursor's `unread` and its records' findings stay as they were (`pg_security_place_unread()`).
- Reasons and "What to do" for the section: `pg_security_content_rule_text($kind)`.
- The joined run `pg_security_scan_run()` calls it after the files and keeps its cursor in the `security_scan` row (`security-scan-section.md`).

Tests: `tests/security_content_test.php`.
