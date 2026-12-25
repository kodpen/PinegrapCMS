---
name: office-csv-character-sets
description: Which character sets the Character set choice above a .csv or .tsv preview offers: UTF-8 and the guessed page as buttons, every other page this server reads in the "Other" list, how each is named
module: office
---

## Which character sets can a .csv be read in above its sheet?
- UTF-8 and the page the file was guessed to be in (for a UTF-8 file the page of the site's own language) are the two buttons, one press away. Every other page the software can read stands in the list beside them, whose resting word is "Other": Windows-1250 to 1258, Shift_JIS, EUC-KR, GB18030, Big5 and Windows-874.
- Why: the guess follows the site's language and country (`core/text-file-code-pages.md`), and a wrong one could not be put right. A Russian price list on a German site showed wrong letters, and no button read it right.
