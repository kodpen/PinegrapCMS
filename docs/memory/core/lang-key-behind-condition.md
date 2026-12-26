---
name: lang-key-behind-condition
description: A text that stands behind a condition inside lang() is checked for its Turkish too; what the check cannot see
module: lang_files
---

# A translation key behind a condition

## Which texts of the code are asked of the language file?

`tools/check_lang.php` asks for the text written straight in `lang('…')` and
`'string' => '…'`, and for both sides of a condition in the same places:
`'string' => $one ? 'Makes a record.' : 'Makes {var:1} records.'`,
`lang($on ? 'On' : 'Off')`, `$a ?: 'B'`, `$a ?? 'B'`
(`pg_lang_conditional_keys()`, `includes/fn/lang_files.php`).

## What does it still not see?

A text put in a variable first and given to `lang($text)`, one handed to
another function inside the call, and one joined with a dot. Write the
condition around whole texts, inside `lang()`.

## What did this fix?

"Makes these 1 new records at once." stood in English on an assistant's card
in a Turkish talk, with its two sisters for changing and deleting, and the
log line of a new design was never translated: the check read only the
plain form. Found and closed in #21693.
`tests/lang_conditional_keys_test.php` holds the card files.

## How is one record said apart from many?

As two sentences, each a key of its own (`'Makes a record.'` /
`'Makes {var:1} records.'`), both written in the call's condition, so the
check asks for both.
