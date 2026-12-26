---
name: pdf-long-table-speed
description: Why a PDF with a long table (the ERP reconciliation letter, an account's statement) is slow to lay out in dompdf, and what keeps it quick
---

## Where does the time of a long letter go?
- Into dompdf laying out the table, not into the database: a letter lists at most 400 movements, so an account of 30,000 costs the PDF as much as one of 400. The figures and what is done about them follow here.
