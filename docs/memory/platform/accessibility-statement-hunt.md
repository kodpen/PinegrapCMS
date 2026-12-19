---
name: accessibility-statement-hunt
description: Bug hunt of the accessibility statement (2026-12-18): widget claimed no limitations before the first check, missing Assessment section, ISO dates, lost line breaks; what read clean
module: widgets_accessibility
---

## What did the hunt of 2026-12-18 fix?
- Before the first full check the widget said "The automatic check found no known limitations." (`no_limitations` was true with no rows) while the print view said they follow the first check. Now `no_limitations` needs a finished pass and the new `a11y_unchecked` flag shows the print view's sentence.
- The widget had no "Assessment approach" section: the print view had it, the starter tree and the tokens did not. New token `__a11y_assessment` and a section between Feedback and Enforcement procedure.
- Statement date and last check were shown as `2026-11-02` to visitors. Now `pg_a11y_statement_date_text()`: month name in the page language, site's day/month order.
- Contact, feedback, enforcement and scope typed on several lines (a postal address) ran onto one line in the widget. Now `<br>`, escaped once.
- An existing site's widget tree keeps its old sections: a designer adds the new section or note from the palette (`__a11y_assessment`, flag `a11y_unchecked`).

## What read clean?
- Settings save (`privacy.save.php`): every field posted, cleaned by `pg_a11y_statement_clean()`, CRLF made LF before the cut so the textarea `maxlength` matches; all empty deletes the row; the native date input posts ISO, which the clean-up keeps.
- Escaping: `&`, quotes and `<` in any field are escaped exactly once in the print view and the widget; `lang()` fills `{var:N}` raw and the caller escapes.
- The print view's `lang` attribute follows the page language; the conformance and limitation labels use `lang()`, so a page in another language reads them in it.
- Conformance verdict, limitation order and the "M of N pages" assessment text: covered by `tests/a11y_statement_test.php`.

## What was left?
- `json_encode()` of the settings fails on invalid UTF-8 and the save would then delete the row; browsers post valid UTF-8, so not seen by ordinary steps.
