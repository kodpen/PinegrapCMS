<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the gallery view of a workflow table: its rows as the Board's
 * cards in a wrapping grid on the tables screen
 * (workspace_wtables.php?id=N&view=gallery), each with a cover from the
 * file a record link column holds and the first columns as value lines.
 * What is here only shapes rows the store read; a card opens its row in the
 * row drawer, written as any row is (ws_wtable_row_update()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Cards a page of the gallery shows, as many as a page of the table's rows. */
const WS_WTABLE_GALLERY_CARDS = 100;

/** Value lines a card shows under its title. */
const WS_WTABLE_GALLERY_LINES = 3;

/**
 * The columns a gallery can take its covers from: the record link columns
 * that may hold a file (their kinds name files, or name none).
 *
 * @param array $columns column id => column
 * @return array column id => name
 */
function ws_wtable_gallery_cover_columns($columns)
{
    $out = array();

    foreach ((array) $columns as $id => $column) {
        $kinds = (array) ($column['options']['kinds'] ?? array());

        if ((($column['type'] ?? '') === 'link') && (empty($kinds) || in_array('file', $kinds, true))) {
            $out[(int) $id] = (string) $column['name'];
        }
    }

    return $out;
}

/**
 * The column the covers come from: the one asked for when it can hold a
 * file, else the table's first such column.
 *
 * @param array $columns column id => column
 * @param mixed $asked   the column id from the address
 * @return int 0 when the table has none
 */
function ws_wtable_gallery_column_id($columns, $asked)
{
    $covers = ws_wtable_gallery_cover_columns($columns);

    if (is_scalar($asked) && isset($covers[(int) $asked])) {
        return (int) $asked;
    }

    return empty($covers) ? 0 : (int) array_keys($covers)[0];
}

/**
 * The file a row's cover column links, 0 when it links none.
 *
 * @param array $row       ws_wtable_row_out()
 * @param int   $column_id the cover column, 0 for none
 * @return int
 */
function ws_wtable_gallery_file_id($row, $column_id)
{
    $value = ((int) $column_id > 0) ? ($row['cells'][(int) $column_id] ?? null) : null;

    return (is_array($value) && (($value['kind'] ?? '') === 'file')) ? (int) ($value['id'] ?? 0) : 0;
}

/**
 * A row as a card: its first filled text cell as the title (else "Row n"),
 * then the first columns but the title's and the cover's as value lines,
 * an empty one too, so the cards line up.
 *
 * @param array $row       ws_wtable_row_out()
 * @param array $columns   column id => column
 * @param int   $cover_id  the cover column, 0 for none
 * @param array $people    user id => brief, for person cells and linked rows
 * @return array id, number, title, revision, lines (label, text)
 */
function ws_wtable_gallery_card($row, $columns, $cover_id, $people)
{
    $title = '';
    $title_id = 0;
    $lines = array();

    // The title's column: the first filled text one, else the first text
    // one, which then gives no value line of its own beside "Row n".
    foreach ((array) $columns as $id => $column) {
        if (($column['type'] === 'text') && ($title === '')) {
            $text = trim(ws_wtable_screen_cell_text($column, $row['cells'][$id] ?? null, $people));
            $title_id = (($text !== '') || ($title_id === 0)) ? (int) $id : $title_id;
            $title = mb_substr($text, 0, 200);
        }
    }

    foreach ((array) $columns as $id => $column) {
        if ((count($lines) >= WS_WTABLE_GALLERY_LINES) || ((int) $id === $title_id) || ((int) $id === (int) $cover_id)) {
            continue;
        }

        $text = trim(ws_wtable_screen_cell_text($column, $row['cells'][$id] ?? null, $people));

        if (($column['type'] === 'formula') && isset($row['formula_errors'][$id])) {
            $text = '#' . strtoupper((string) $row['formula_errors'][$id]);
        }

        $lines[] = array('label' => (string) $column['name'], 'text' => mb_substr($text, 0, 120));
    }

    return array(
        'id'       => (int) $row['id'],
        'number'   => '#' . ws_wtable_row_label($row),
        'title'    => ($title !== '') ? $title : lang(array('string' => 'Row {var:1}', 'vars' => ws_wtable_row_label($row))),
        'revision' => (int) $row['revision'],
        'lines'    => $lines,
    );
}

/**
 * The pictures of the rows' covers as this reader may see them: the
 * card-sized copy of the file each row's cover column links, when it is a
 * picture still in Files and readable by the reader, as a task's cover is
 * chosen (ws_task_files_read(), ws_task_cover_choice()).
 *
 * @param array $viewer
 * @param array $rows      ws_wtable_rows()
 * @param int   $cover_id  the cover column, 0 for none
 * @return array row id => picture address
 */
function ws_wtable_gallery_covers($viewer, $rows, $cover_id)
{
    $refs = array();

    foreach ((array) $rows as $row) {
        $file_id = ws_wtable_gallery_file_id($row, $cover_id);

        if ($file_id > 0) {
            $refs[(int) $row['id']] = array('file' => array($file_id), 'product' => array());
        }
    }

    $out = array();

    foreach (empty($refs) ? array() : ws_task_files_read($viewer, $refs) as $row_id => $read) {
        $cover = ws_task_cover_choice(0, ws_task_files_thumbs($read['files']));

        if ($cover) {
            $out[(int) $row_id] = (string) $cover['url'];
        }
    }

    return $out;
}

/**
 * What the address of the gallery carries after ?id=N: the view and the
 * cover column.
 *
 * @param int $column_id 0 for none
 * @return string '&…'
 */
function ws_wtable_gallery_qs($column_id)
{
    return '&view=gallery' . (((int) $column_id > 0) ? '&by=' . (int) $column_id : '');
}

/**
 * The cards in a wrapping grid: the cover across a card's top, its number,
 * title and value lines (an empty value as a dash). A writer's card opens
 * its row in the row drawer; a reader's is only shown.
 *
 * @param array[] $cards  ws_wtable_gallery_card()
 * @param array   $covers row id => picture address
 * @param string  $open   the address a row id follows to open it, '' for a reader
 * @return string HTML
 */
function ws_wtable_gallery_html($cards, $covers, $open)
{
    $items = '';

    foreach ((array) $cards as $card) {
        $cover = (string) ($covers[(int) $card['id']] ?? '');
        $inner = (($cover !== '') ? '<img class="ws-cb-cover" src="' . h($cover) . '" alt="" loading="lazy" decoding="async">' : '')
            . '<div class="ws-cb-card-top"><span class="ws-cb-number">' . h($card['number']) . '</span></div>'
            . '<div class="ws-cb-title">' . h($card['title']) . '</div>';

        foreach ((array) $card['lines'] as $line) {
            $inner .= '<div class="ws-cb-sub"><span class="fg-secondary">' . h($line['label']) . ':</span> ' . h(($line['text'] !== '') ? $line['text'] : '—') . '</div>';
        }

        $class = 'ws-cb-card ws-cb-row ws-wt-gallery-card' . (($cover !== '') ? ' ws-cb-has-cover' : '');

        $items .= '<div class="ws-wt-gallery-item" role="listitem">'
            . (($open !== '')
                ? '<a class="' . $class . '" href="' . h($open . (int) $card['id'] . '#ws-wt-row-form') . '">' . $inner . '</a>'
                : '<div class="' . $class . '">' . $inner . '</div>')
            . '</div>';
    }

    return '<div class="ws-wt-gallery" role="list">' . $items . '</div>';
}

/**
 * The gallery's own rules beside the Board's cards: a grid of cards as wide
 * as the room allows, at least 14 rem each (one column on a phone), a card
 * that is a link keeping the card's text colours.
 *
 * @return string HTML
 */
function ws_wtable_gallery_style()
{
    return '<style>
@layer custom {
    .ws-wt-gallery {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr));
        gap: .75rem;
    }
    .ws-wt-gallery-item {
        display: flex;
        min-width: 0;
    }
    .ws-wt-gallery-card {
        display: block;
        flex: 1 1 auto;
        min-width: 0;
        color: var(--pg-fg-body);
        text-decoration: none;
    }
    div.ws-wt-gallery-card {
        cursor: default;
    }
    .ws-wt-gallery-card .ws-cb-sub {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
}
</style>';
}
