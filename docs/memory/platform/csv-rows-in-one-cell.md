---
name: csv-rows-in-one-cell
description: A comma CSV export opened and saved by a spreadsheet whose list separator is a semicolon has every row in one cell: how pg_csv_open() takes the rows out again, and when it refuses the file
---

## Why did Import Products say "The file has no name column" to its own export?
- Excel set to a language whose list separator is `;` opens a comma file with every row in one cell and saves each row back as one quoted cell (#21117).
