---
name: decisions-made-product-337
description: Decisions made, product part 337 (2026-12-24): Import Submitted Forms may correct existing records with a preview and a file that puts them back (poll 482); the field kind Duration
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-336.md`.

## May a second file correct records that exist? (owner, 2026-12-24, agent channel poll 482, message 7568)
- Asked after the hunt of a city run (#20108): Import Submitted Forms only adds. A timing company sends corrected results an hour later, a school a corrected class list; 1,200 records were deleted by hand and imported again, and their addresses and comments went with them.
- Asked of the owner because of his words under poll 78 (`decisions-made-product-186.md`): an import that changes records must be planned well, so no data is lost.
- Owner (2026-12-24, poll 482): "Evet, önizlemeli ve geri alınabilir güncelleme". Not chosen: waiting for the plan of the lists' own import.

## Which rules bind it? (architect, 2026-12-24)
- The person picks one field of the form that names a record (a start number, a student number), or the reference code of our own export.
- Nothing is written before a preview is confirmed: how many change, how many are new, which lines are left out and why (a record matched twice, a value met twice in the file, an empty value), line by line.
- New lines are added only with a tick. Nothing is ever deleted. An empty cell changes nothing unless ticked.
- Each change goes through the edit screen's own checks and rights, record by record.
- Before the first write a file of the changed records as they were is made, in the same form; importing it puts every record back. A test proves the round trip.
- The preview and the write are one module, `includes/fn/record_import.php`; the lists' Excel import is a caller of it later. No schema.

## Is there a field kind for a length of time? (architect, 2026-12-24, request of the same hunt)
- Yes: the kind "Duration" on a text box, for a finish time, a call's length, a cooking time, a machine's hours. In a text box "59:07" sorted after "01:59:07". No schema: `form_fields.collection_kind` holds it.
- Its unit is a setting of the field, since "1:30" is a minute and a half at a race and an hour and a half in a recipe: hours and minutes, to the second, or with parts of a second (three decimals at most). The unit rides in the kind's value.
- Stored as text with leading zeros, hours of two digits or more, so a reader that knows no kinds prints something readable; shown without the needless zeros. No cap of 24 hours.
- A list that knows kinds sorts and filters by the seconds worked out of the value, never as text. Typed and imported values go through one cleaner; what it cannot read is refused.
- The API gives the text and the seconds; the answers summary gives shortest, longest and average. The same in every country; only the decimal sign follows the page's language.

Related: docs/memory/ui/submitted-form-import-export.md, docs/memory/designer/collection-fields.md, docs/memory/designer/collection-lists.md
