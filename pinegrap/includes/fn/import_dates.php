<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The line an import screen shows before the import when the chosen file has
 * dates that can be read both ways (05/04/2026): it names the order of day
 * and month they are read in. Import Contacts, Import Users, Import Key
 * Codes and Import Submitted Forms draw it, ask about the chosen file and
 * answer with the functions here; a screen gives what reads its date cells.
 *
 * A screen's "readers" are a function of the file's headings that returns
 * the date columns: column index => function (cell) that returns the date
 * the import would store, '' for none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');

/**
 * Whether a cell is stored as a date that would be another day with day and
 * month the other way round: 05.04.2026, but not 29.10.2026, 05.05.2026 or
 * a date written year first. Pure but for the reader.
 *
 * @param mixed    $cell
 * @param callable $read the cell => the stored date, '' or null for none
 * @return bool
 */
function pg_import_dates_two_ways($cell, $read)
{
    $text = trim(pg_csv_formula_unguard(trim((string) $cell)));
    $turned = preg_replace('/^([0-9]{1,2})(\s*[-,\/.]\s*)([0-9]{1,2})(?=\s*[-,\/.]\s*[0-9]{4})/', '$3$2$1', $text);

    if ($turned === $text) {
        return false;
    }

    $stored = (string) $read($text);
    $other = (string) $read($turned);

    return ($stored !== '') && ($other !== '') && ($stored !== $other);
}

/**
 * Which of the screen's lines the file's dates bring: the marks, among
 * $marks, that the dates readable both ways are written with. A mark without
 * a line of its own counts for the first one. Reads no further than it must.
 * Pure but for the readers.
 *
 * @param iterable $tables  the file's tables (pg_import_dates_tables()), each
 *                          as its rows with the headings first
 * @param callable $readers headings => column index => reader of its cells
 * @param array    $marks   the marks the screen has a line for: '/', '.'
 * @return array those of $marks the file brings, in their order
 */
function pg_import_dates_marks($tables, $readers, $marks)
{
    $found = array();

    foreach ($tables as $rows) {
        $columns = null;

        foreach ($rows as $row) {
            if ($columns === null) {
                $columns = $readers($row);

                if (!$columns) {
                    break;
                }

                continue;
            }

            foreach ($columns as $key => $read) {
                $cell = $row[$key] ?? '';

                if (!pg_import_dates_two_ways($cell, $read)) {
                    continue;
                }

                $mark = preg_match('/^\D*[0-9]{1,2}\s*([-,\/.])/', (string) $cell, $parts) ? $parts[1] : '';
                $found[in_array($mark, $marks, true) ? $mark : $marks[0]] = true;

                if (count($found) === count($marks)) {
                    return $marks;
                }
            }
        }
    }

    return array_values(array_filter($marks, function ($mark) use ($found) {
        return isset($found[$mark]);
    }));
}

/**
 * The tables of an uploaded file, each as its rows with the headings first:
 * one for a CSV file, one a sheet for a workbook, whose sheet is chosen
 * after the upload. A file that cannot be read gives none.
 *
 * @param string        $path     the file on disk
 * @param string        $name     its name
 * @param callable|null $read_row (handle, separator, number of headings, 0
 *                                for their own row) => the next row of a CSV
 *                                file, for a screen that reads its rows itself
 * @param string        $encoding the character set picked for a CSV file
 * @param array|null    $read     set to what a CSV file was read as
 *                                (pg_csv_read_state()) once the first table
 *                                is asked for; null for a workbook
 * @return Generator of iterables of rows, by the sheet's name ('' for a CSV)
 */
function pg_import_dates_tables($path, $name, $read_row = null, $encoding = '', &$read = null)
{
    $read = null;
    $kind = pg_sheet_import_content_kind($path, $name);

    if ($kind === '') {
        $handle = pg_csv_open($path, $error, $encoding, $read);

        if ($handle) {
            $separator = pg_csv_read_separator($handle);
            $rows = function () use ($handle, $separator, $read_row) {
                $width = 0;

                while ($row = $read_row ? $read_row($handle, $separator, $width) : pg_csv_row_read($handle, $separator, $width)) {
                    $width = ($width > 0) ? $width : count($row);
                    yield $row;
                }
            };
            yield '' => $rows();
            fclose($handle);
        }

        return;
    }

    foreach (pg_sheet_names($path, $kind, $error) as $sheet => $sheet_name) {
        $rows = function () use ($path, $kind, $sheet) {
            $started = false;

            foreach (pg_sheet_rows($path, $kind, $error, $sheet) as $cells) {
                $row = array_map('pg_sheet_import_cell_text', $cells);
                // The first row with text is the header (pg_sheet_import_csv()).
                $started = $started || !pg_csv_row_blank($row);

                if ($started) {
                    yield $row;
                }
            }
        };
        yield $sheet_name => $rows();
    }
}

/**
 * The marks of pg_import_dates_marks() and, from the same reading of the
 * file, the headings and the number of records of each table; a table
 * without a row is none. Pure but for the readers.
 *
 * @param iterable $tables  pg_import_dates_tables()
 * @param callable $readers headings => column index => reader of its cells
 * @param array    $marks   the marks the screen has a line for
 * @return array 'marks', 'tables' => list of 'name', 'headings', 'records'
 */
function pg_import_dates_told($tables, $readers, $marks)
{
    $found = array();
    $told = array();

    foreach ($tables as $name => $rows) {
        $table = array('name' => (string) $name, 'headings' => null, 'records' => 0);
        $counted = (function () use ($rows, &$table) {
            foreach ($rows as $row) {
                if ($table['headings'] === null) {
                    $table['headings'] = $row;
                } elseif (!pg_csv_row_blank($row)) {
                    $table['records']++;
                }

                yield $row;
            }
        })();
        $found = array_merge($found, pg_import_dates_marks(array($counted), $readers, $marks));

        // The dates are known before the end of the file, its length is not.
        while ($counted->valid()) {
            $counted->next();
        }

        if ($table['headings'] !== null) {
            $told[] = $table;
        }

        unset($table);
    }

    return array('marks' => array_values(array_intersect($marks, $found)), 'tables' => $told);
}

/**
 * Answers the script's question about the posted file in JSON and ends the
 * request: 'marks' are the lines to show, 'set' the sentence about the file's
 * character set (pg_csv_set_told()). The token is checked here, as a
 * refusal must be JSON as well.
 *
 * @param callable      $readers  headings => column index => reader of its cells
 * @param array         $marks    the marks the screen has a line for
 * @param callable|null $read_row pg_import_dates_tables()
 * @param callable|null $tell     the tables of pg_import_dates_told() => HTML
 *                                about the file, answered as 'told'
 * @return void
 */
function pg_import_dates_answer($readers, $marks = array('/'), $read_row = null, $tell = null)
{
    $session_token = (string) ($_SESSION['software']['token'] ?? '');
    $token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';
    header('Content-Type: application/json; charset=utf-8');

    if (($session_token === '') || !hash_equals($session_token, $token)) {
        http_response_code(403);
        echo json_encode(array('status' => 'error', 'code' => 'token', 'message' => lang('Your session expired. Reload the page and try again.')));
        exit();
    }

    $upload = (isset($_FILES['file']) && is_array($_FILES['file'])) ? $_FILES['file'] : array();

    if (!is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
        http_response_code(400);
        echo json_encode(array('status' => 'error', 'code' => 'file', 'message' => lang('Please select a file.')));
        exit();
    }

    $tables = pg_import_dates_tables($upload['tmp_name'], (string) $upload['name'], $read_row, pg_csv_set_posted(), $read);

    if ($tell === null) {
        $answer = array('status' => 'success', 'marks' => pg_import_dates_marks($tables, $readers, $marks));
    } else {
        $told = pg_import_dates_told($tables, $readers, $marks);
        $answer = array('status' => 'success', 'marks' => $told['marks'], 'told' => $tell($told['tables']));
    }

    echo json_encode($answer + array('set' => pg_csv_set_told($read)));
    exit();
}

/**
 * The line, hidden until pg_import_dates_script() shows it.
 *
 * @param array $lines mark => sentence (plain text); null for the site's
 *                     order alone
 * @return string HTML for the card that holds the file box (#file)
 */
function pg_import_dates_line($lines = null)
{
    $output = '';

    foreach ($lines ?? array('/' => pg_import_cell_date_order_text()) as $mark => $text) {
        $output .= '<div data-import-dates-mark="' . h($mark) . '"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>' . h($text) . '</div>';
    }

    return '<div role="status"><div class="alert theme-primary py-3 px-5 small my-3" id="import_dates" hidden>' . $output . '</div></div>';
}

/**
 * The script that shows the line, printed after the form. On a form with
 * pg_csv_set_field() it sends the set picked, asks again when that changes,
 * and says beside it what the file was read as.
 *
 * @param string $url    the screen, which answers read_dates=1 with
 *                       pg_import_dates_answer()
 * @param string $picker id of a select the answer depends on, sent under its
 *                       name; without a choice nothing is asked. '' for none
 * @param string $told   id of the box that shows the answer's 'told', '' for
 *                       a screen that says nothing more
 * @return string HTML
 */
function pg_import_dates_script($url, $picker = '', $told = '')
{
    $tell = ($told === '') ? '' : '
                        document.getElementById("' . escape_javascript($told) . '").innerHTML = ';

    return '<script>
                // Asks the server whether the chosen file has dates that can
                // be read both ways, and shows the line that names the date
                // order. Without an answer it is shown: it is true of any file.
                (function () {
                    var box = document.getElementById("file");
                    var picker = document.getElementById("' . escape_javascript($picker) . '");
                    var line = document.getElementById("import_dates");
                    var parts = line.querySelectorAll("[data-import-dates-mark]");
                    var set = document.getElementById("csv_set");
                    var setTold = document.getElementById("csv_set_told");
                    var asked = 0;
                    // marks: the lines to show, null for all of them.
                    var draw = function (marks) {
                        for (var i = 0; i < parts.length; i++) {
                            parts[i].hidden = !!marks && (marks.indexOf(parts[i].getAttribute("data-import-dates-mark")) === -1);
                        }
                        line.hidden = !!marks && !marks.length;
                    };
                    var ask = function () {
                        var turn = ++asked;
                        var file = (box.files && box.files.length) ? box.files[0] : null;
                        draw([]);
                        if (setTold) { setTold.textContent = ""; }' . (($tell === '') ? '' : $tell . '"";') . '
                        if (!file || (picker && (picker.value === ""))) { return; }
                        var data = new FormData();
                        data.append("token", box.form.elements.token.value);
                        data.append("read_dates", "1");
                        if (picker) { data.append(picker.name, picker.value); }
                        if (set) { data.append(set.name, set.value); }
                        data.append("file", file, file.name);
                        fetch("' . escape_javascript($url) . '", { method: "POST", body: data, credentials: "same-origin" }).then(function (response) {
                            return response.json();
                        }).then(function (answer) {
                            if (turn === asked) { draw(Array.isArray(answer.marks) ? answer.marks : null); }
                            if ((turn === asked) && setTold) { setTold.textContent = answer.set || ""; }' . (($tell === '') ? '' : '
                            if (turn !== asked) { return; }' . $tell . 'answer.told || "";') . '
                        }).catch(function () {
                            if (turn === asked) { draw(null); }
                        });
                    };
                    box.addEventListener("change", ask);
                    if (picker) { picker.addEventListener("change", ask); }
                    if (set) { set.addEventListener("change", ask); }
                    // A file the browser put back on return to the page.
                    window.addEventListener("pageshow", ask);
                })();
            </script>';
}

/**
 * The readers of a key code file: its first expiration_date column.
 *
 * @param array  $headings
 * @param string $date_format month_day | day_month
 * @return array
 */
function pg_key_code_import_date_readers($headings, $date_format)
{
    $key = array_search('expiration_date', array_map('pg_key_code_import_column', $headings), true);

    return ($key === false) ? array() : array($key => function ($cell) use ($date_format) {
        $date = pg_key_code_import_date($cell, $date_format);

        return ($date === '0000-00-00') ? '' : (string) $date;
    });
}

/**
 * The lines of Import Key Codes. pg_key_code_import_date() reads a date with
 * dots day first on every site and the others in the site's order, so on a
 * month-first site each writing has its own line.
 *
 * @param string $date_format month_day | day_month
 * @return array mark => sentence
 */
function pg_key_code_import_date_lines($date_format)
{
    $read = function ($cell) use ($date_format) {
        return (string) pg_key_code_import_date($cell, $date_format);
    };
    $lines = array('/' => pg_import_cell_date_order_text('05/04/2026', $read));

    if ($read('05.04.2026') !== $read('05/04/2026')) {
        $lines['.'] = pg_import_cell_date_order_text('05.04.2026', $read);
    }

    return $lines;
}
