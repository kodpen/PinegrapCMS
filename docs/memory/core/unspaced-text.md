---
name: unspaced-text
description: Chinese, Japanese, Thai and Korean texts: how the site search looks inside a run without blanks, word counts, short searches, CSV code pages, full-width typing, Enter in an input method
module: unspaced_text
---

## How does the advanced site search find "京都" in "京都旅行の案内"?
- `pg_search_index_match($query)` (`includes/fn/site_search.php`) gives the search widget and the legacy page their condition and score. A text with a Han, kana, Thai, Lao, Khmer, Burmese or Hangul letter goes to `pg_search_unspaced_match()`: LIKE over `search_items`. Any other text stays a fulltext search, unchanged.
- Why LIKE: InnoDB files the run between two blanks as one word and leaves out words under three letters ("서울"), so only a whole sentence was found. The ngram parser would be a schema change and MariaDB has none.
- A run is cut into words (`pg_unspaced_word_parts()`): Han letters in pairs, a katakana run, a hiragana run of two or more. Every word has to be there; the whole run ranks first. A Thai run stays whole. `"…"`, `「…」` is a phrase, `-word` leaves out.
- Width, hiragana/katakana and one or two code points (NFC/NFD) are alike to `utf8mb4_unicode_ci`. Half-width katakana with a separate voice mark (ｶﾞ) is not.
- A featured result needs a keyword that is the typed text itself.

## How long must a typed text be?
- `pg_search_text_length()` / `window.pgTyping.length()` count such a letter as two: "茶", "林", "김" search the Workspace, the counter sale's boxes, the invoice's product box. Article suggestions ask from two letters.

## How are words counted?
- `pg_text_word_count()` (SEO score, thin content, read_posts, document sort; twin `words()` in `pg_document_reader.js`): two Chinese or Japanese letters or five Thai ones a word, an estimate. Before, a whole text was one word.

## Which code page is a CSV read in?
- `pg_csv_country_encoding()`: Shift_JIS is told by its bytes on any site; Korean, Chinese and Thai pages only when the site's own language is that one, since their bytes are also Cyrillic or Turkish letters. The letters must stand in runs. Asked by `pg_text_file_encoding()`, which every reader of a text or CSV file uses ([[text-file-code-pages]]).

## What do full-width digits do?
- `pg_full_width_plain()`: a posted number (`pg_posted_digits()`), a phone number and an e-mail address typed with the input method on ("０９０ー１２３４", "＠") are stored plain. A street or a name stays as typed.

## Why did Enter save half a word?
- `assets/js/pg_typing.js`, loaded first in the panel, ends Enter, Escape, Tab and arrow keys of a word still being composed before any screen's listener; Safari marks the last Enter only by keyCode 229. A new Enter handler in the panel needs no check of its own. A site page has no such script: test `e.isComposing||e.keyCode===229` there.

Tests: `tests/unspaced_text_test.php`.

Related: docs/memory/core/no-spaces-letters-hunt.md, docs/memory/designer/site-search-query-and-freshness.md
