---
name: output-escaping
description: Escaping output: h() for every value in HTML, liveform values raw, lang() in handlers via json_encode(), raw & in query strings, lang() {var:N} values, form labels as text, _sdT(), PHP tags
---

## Which helper escapes what?
- `h($val)` (`htmlspecialchars`, `ENT_QUOTES`, `includes/fn/core.php`) for every value that goes into HTML, attributes included. `null` prints as `''`, so no guard is needed (`request-parameter-arrays.md`).
- Give `h()` an address with a plain `&` between query parameters: it encodes `&` itself, so a hand-written `&amp;` comes out as `&amp;amp;` and the parameter is lost.
- `h()` and `escape_javascript()` are not URL validators; a user-given address after `HOSTNAME`: `platform/redirect-after-hostname.md`.
- In the designer's JavaScript `_sdT()` returns raw text: `esc(_sdT('...'))` wherever it goes into HTML.
- Panel JS row from JSON: stored text via `.text()`, server markup via `.html()` (`ui/barcode-scanner-detection.md`).

## Does liveform escape what it prints?
- A field's value: yes, select option values too (#13721). `output_field()` prints `value="' . h($value) . '"`, so pass the raw value; a pre-escaped one shows as entities and a save posts them back. Fixed in the ERP and waybill line editors: `Ali'nin &` showed as `Ali&#039;nin &amp;` and gained an `&amp;` layer per save (`tests/erp_names_escaping_test.php`).
- Select option and group labels: yes, raw or already `h()`ed (`option_text()` keeps an entity that is there), and in a template's select (`prepare()`) an unmarked value too (#17932).

## Does lang() escape its {var:N} values?
- No. `lang(array('string' => '... {var:1}', 'vars' => $x))` inserts `$x` as is, and `liveform` prints notices, warnings and errors as raw HTML. A stored name or URL that goes into a notice must be wrapped: `'vars' => h($name)`.
- Fixed in #541: an anonymous OAuth dynamic registration (`pg_oauth_register()`) could plant `<img onerror>` in `client_name`, which ran in the panel when a manager removed or re-enabled the client on `api_settings.php`; the same shape covered device names and webhook URLs there and the ended connection on `connected_apps.php`. Its app drawer's Owner line (`openApp()`) goes through `esc()`.

## How does translated text go into an inline handler?
- `lang()` is raw, so `onclick="pgConfirm({message:'` + `lang(...)` + `'})"` breaks on the first apostrophe of any language. Pass the texts as `json_encode()` of an options array and wrap the whole handler in `h()` (`pg_user_form_reset_password_button()`, `includes/forms/user_form.php`). Fixed: Edit User's Reset & Send Password did nothing in English ("user's") (`tests/user_screens_names_test.php`). Site Log's Delete All Error Logs (`view_log.php`) broke the other way: its Turkish text had an apostrophe, the handler did not compile and the form deleted the error_log files without asking (#3263, `tests/notice_button_names_test.php`).

## Is a form field's label HTML?
- No. `fields.label` is the plain text the field editor's `<input>` accepted; only an information field's `information` column is rich text. So it goes through `h()` everywhere: the panel's form screens, the validation messages, the classic front-end renderers (`includes/fn/content.php`, `get_form_item_view.php`), the widget renderer and the order preview, receipt and product form layouts (#17932).
- A designed form's label, legend or option read from a content node (markup) is stored as text by `_pg_cf_node_text()`. An old `&amp;` goes with the next save.
- Still raw: the View Order template and the custom form layouts (#18008), and a site's own older layout file. Label markup shows as text (owner, 2026-10-28; PR #2780, `tests/form_label_escaping_test.php`).

## What about PHP tags in raw markup?
- Markup printed raw into a page (page text, rich product descriptions, imported HTML) goes through `pg_defuse_php_tags()`, because the assembled page may be evaluated as PHP: `php-regions-eval-and-content.md`.

Related: security-helpers-and-secret-storage.md; Site Log lines are plain text: message-carried-values.md
