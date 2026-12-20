---
name: translate-glossary-keep-patterns
description: pg_tr_keep_patterns(): how a glossary term marked "Keep as written" is matched in a text, entity forms included, and the three helpers that use the patterns
---

## What does a kept term's pattern match?

`pg_tr_keep_patterns()` (`includes/translate/engines.php`) builds one pattern a term: the term as a whole word (no letter or digit just before or after it), as spelled when the glossary marks it exact case, in any case otherwise.

Inline texts are stored as HTML, so each `&`, `<`, `>` of the term also matches its entity (`&amp;`, `&lt;`, `&gt;`, or the numeric form) and each space also matches a no-break space (`&nbsp;`, `&#160;` or the U+00A0 character). "Ben & Jerry" is found in `Ben &amp; Jerry`, "Kodpen CMS" in `Kodpen&nbsp;CMS`.

## Who uses the patterns?

- `pg_tr_google_protect()` (`engine_google.php`): wraps each match in a `notranslate` span before the text goes to Google Cloud Translation.
- `pg_tr_runs_split()`: a match is a fixed piece, never sent to an engine.
- `pg_tr_result_check()`: a text that is only kept terms is not marked suspicious when the answer equals the source (`content-translation-result-check.md`).

## What was the symptom before #17068?

The term was quoted only as written, so in stored inline HTML a term with `&` or a no-break space matched nothing: Google translated the brand name, the runs splitter sent it to the engines, and a text that was only that term was marked suspicious. Tests: `tests/translate_engines_test.php`.
