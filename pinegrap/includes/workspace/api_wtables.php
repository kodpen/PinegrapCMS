<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - workflow tables in the external API: the tables the owner of
 * the application reaches, their columns, rows and shares. The checks are
 * the store's own (includes/workspace/wtables.php, wtable_rows.php,
 * wtable_shares.php), so a dry run meets the refusals the real call meets.
 *
 * Reading and writing tables, columns and rows are MCP tools, as notes are.
 * Deleting a table or a column cannot be undone, so neither is a tool.
 * Sharing widens who reads a table, so it is the person's own: from their
 * team devices session only, no MCP tool, and refused to the application an
 * assistant works through. The application Claude works through reads a
 * table that reaches the owner only through a channel just where Claude may
 * be asked, as it reads the channel itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The route rows.
 *
 * @return array
 */
function ws_wtable_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $column_id = array('name' => 'column_id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    // The query of the rows listing, which the export takes too.
    $query_where = array('name' => 'where', 'in' => 'query', 'type' => 'string', 'max_length' => 4000,
        'description' => 'A JSON list of at most ' . WS_WTABLE_WHERE_MAX . ' conditions, each {"column": column id, "op": eq|neq|lt|gt|lte|gte|contains|not_contains|starts|empty|not_empty, "value": text}. A column compares by its type: text without case (contains, starts), number, money and formula by size (money in minor units, 1250 for 12.50), a date as YYYY-MM-DD or YYYY-MM-DD HH:MM, a status by its key, a checkbox as 1 or 0, a person or a linked record by its number, a list by an item it holds or not (contains, not_contains). An unfit comparison or value answers 422.');
    $query_join = array('name' => 'join', 'in' => 'query', 'type' => 'enum', 'values' => ws_wtable_where_joins(), 'default' => 'all', 'description' => 'all: every condition holds; any: one does.');
    $query_sort = array('name' => 'sort', 'in' => 'query', 'type' => 'int', 'min' => 0, 'default' => 0, 'description' => 'The column id the rows are sorted by; 0 keeps the table\'s order. A lookup or rollup column neither sorts nor takes a condition (422).');
    $query_dir = array('name' => 'dir', 'in' => 'query', 'type' => 'enum', 'values' => ws_wtable_sort_directions(), 'default' => 'asc', 'description' => 'desc reverses the order: by no column, the last row first.');
    $row_id = array('name' => 'row_id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $share_id = array('name' => 'share_id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $limits = ws_wtable_limits();

    $table_fields = array(
        array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => $limits['name'], 'description' => 'What the table is called.'),
        array('name' => 'description', 'in' => 'body', 'type' => 'string', 'max_length' => $limits['description'], 'nullable' => true, 'description' => 'A longer text about the table. null or empty clears it.'),
    );

    $column_fields = array(
        array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => $limits['name'], 'description' => 'What the column is called. A formula names other columns by it.'),
        array('name' => 'options', 'in' => 'body', 'type' => 'object', 'description' => 'What the type takes: number and money decimals (0-6; money 2 when left out) and money currency (three letters); date time (true to keep a time HH:MM too); status choices (1-' . $limits['statuses'] . ' objects of key [a-z0-9_-], label and color #rrggbb); link kinds (the record kinds it may point to, all when empty; a name that is none answers kinds_invalid with those there are); list of (text, the default, or number: what its items are, fixed once made); row table (the id of a workflow table the owner reads, whose rows its cells link to, fixed once made: row_table_invalid otherwise); formula expression (other columns by name, as Price * Quantity); lookup link (the id of a row column of this table) and column (the id of a column of the table that row column links to, one the owner reads, neither a row nor a lookup column: lookup_link_invalid, lookup_table_unread, lookup_column_invalid otherwise); rollup table (another table the owner reads), link (the id of its row column that links to this table), op (count, sum, avg, min or max), column (the id of its number, money or formula column to total; ignored by count), where (a list of conditions on its columns, as GET /workspace/tables/{id}/rows takes them) and match (all or any): rollup_table_invalid, rollup_table_unread, rollup_link_invalid, rollup_op_invalid, rollup_column_invalid, rollup_where_invalid otherwise. Sent on a change, it replaces the options.'),
    );

    $errors = ' A refused value answers 422 validation_failed naming the field, with the reason code in the message (name_empty, name_too_long, description_too_long, type_unknown, type_fixed, decimals_invalid, currency_invalid, choices_empty, choice_key_invalid, kinds_invalid, formula_too_long and the like).';
    $cells = 'Cells by column id: text a string, number a number, money an integer in minor units, date YYYY-MM-DD (with HH:MM on a column that keeps a time), person a user id, status a choice key, checkbox true or false, link an object of {kind, id}, row the id of a row of the linked table (one the owner reads: row_table_unread otherwise; a row that is not there answers row_not_found), list a JSON list of strings or numbers (or a text of one item a line; at most ' . $limits['list_items'] . ' items, a text item at most ' . $limits['list_item'] . ' characters); null empties a cell. A formula, lookup or rollup column takes no cell: its value is worked out when the row is read. A lookup gives the cell of the linked row\'s column, as that column keeps it (a formula worked out), and is empty when the row link is empty, the linked row or column is gone or the owner does not read the linked table. A rollup gives the count of the other table\'s rows that link to this row and meet its conditions (0 for none), or the sum, average, smallest or largest value of its column over them (money in minor units, its average rounded; empty when no row gives a value), and is empty when the owner does not read that table.';

    return array(
        array(
            'id'          => 'workspace.tables.list',
            'method'      => 'GET',
            'path'        => '/workspace/tables',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_wtables_list',
            'returns'     => array('list' => 'WorkspaceTable'),
            'summary'     => 'List workflow tables',
            'description' => 'The workflow tables of the owner of the application, those of the channels they read and those shared with them (themselves or in a channel they read), the latest changed first. access says owner, edit (they change its columns and rows) or view. channel_id 0 is a person\'s own table; otherwise the channel\'s, reached through the channel\'s rights. columns is null in the listing; GET /workspace/tables/{id} carries them.',
            'details'     => 'A person\'s table (channel_id 0) is its owner\'s alone: nobody else reaches it but through a share, administrators included, and a table whose owner left the team reaches nobody. A channel\'s table (channel_id the channel) is nobody\'s alone: whoever reads the channel reads it, whoever may write there has edit, whoever may manage the channel has owner, and owner_id only says who made it.',
            'params'      => array(
                array('name' => 'scope', 'in' => 'query', 'type' => 'enum', 'values' => array('all', 'mine', 'channels', 'shared'), 'default' => 'all', 'description' => 'mine keeps the owner\'s own, channels the ones that belong to a channel they read, shared the ones that reach them only through a share.'),
                array('name' => 'channel_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'Only the tables that belong to this channel, as its Tables tab lists them; a channel the owner may not read answers 404.'),
            ),
        ),

        array(
            'id'          => 'workspace.tables.get',
            'method'      => 'GET',
            'path'        => '/workspace/tables/{id}',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_wtables_get',
            'returns'     => 'WorkspaceTable',
            'summary'     => 'One workflow table, with its columns',
            'description' => 'A table the owner of the application reaches, with its columns in order. revision moves on with every change of the columns: a client holding rows reads the columns again when it changed. The rows are read with GET /workspace/tables/{id}/rows.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.tables.create',
            'method'      => 'POST',
            'path'        => '/workspace/tables',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtables_create',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTable',
            'status'      => 201,
            'summary'     => 'Make a workflow table',
            'description' => 'Makes a new table of the owner of the application, with no columns yet: nobody else sees it until they share it. For a table that comes with rows (a file, a note) use workspace.tables.import. With channel_id it is that channel\'s table, read and changed by its people at once: a public or private channel the owner may write in (422 validation_failed channel_unwritable otherwise). A person or a channel keeps at most ' . $limits['tables'] . ' tables: one more is refused with 409 too_many_tables. A refused value answers 422 validation_failed naming the field.',
            'details'     => 'channel_id: the application Claude works through may use it only where Claude may be asked. starter makes the table with the columns of a ready layout, as the "Table" window of the composer and the Data list offer them (' . implode(', ', array_keys(ws_wtable_starters())) . '); name and description left empty take the starter\'s, and samples adds its sample rows. card posts the table\'s card in its channel as the owner, as the window does: a channel table only (422 validation_failed channel_unwritable without a public or private channel_id), and a channel the owner may not post in answers 422 validation_failed message_refused. A card that could not be posted takes the new table back. card_message_id names the card\'s message.' . $errors,
            'params'      => array(array_merge($table_fields[0], array('description' => 'What the table is called. Required without starter; left empty with one, the starter\'s name.')), $table_fields[1],
                array('name' => 'channel_id', 'in' => 'body', 'type' => 'int', 'min' => 0, 'default' => 0, 'description' => 'The channel the table belongs to; 0 or left out for the owner\'s own table.'),
                array('name' => 'starter', 'in' => 'body', 'type' => 'enum', 'values' => array_keys(ws_wtable_starters()), 'nullable' => true, 'description' => 'A ready layout the table is made with: its columns, and its sample rows with samples. null or left out for a table with no columns.'),
                array('name' => 'samples', 'in' => 'body', 'type' => 'bool', 'default' => false, 'description' => 'With starter: add the starter\'s sample rows.'),
                array('name' => 'card', 'in' => 'body', 'type' => 'bool', 'default' => false, 'description' => 'Post the table\'s card in channel_id, as the composer\'s "Table" window does.')),
        ),

        // "Show in the channel" of a channel's table that has no card
        // (wtable_card.php): a message in the owner's name, so a tool as
        // posting a message is.
        array(
            'id'          => 'workspace.tables.card',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/card',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtables_card',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTable',
            'status'      => 201,
            'summary'     => 'Post a channel table\'s card in its channel',
            'description' => 'The table\'s "Show in the channel": posts the card of a channel\'s table that has none as a message in the owner\'s name, and card_message_id names it. Whoever may change the table posts it. A table of a person\'s own answers 422 validation_failed not_channel_table, a table whose card is still in its channel 409 card_exists, a channel the owner may not post in 422 validation_failed message_refused; a table in the bin or out of reach 404.',
            'details'     => 'A table has one card, the newest; a card left in a channel the table was moved from does not count. The application Claude works through may use it only where Claude may be asked.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.tables.import',
            'method'      => 'POST',
            'path'        => '/workspace/tables/import',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtables_import',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTableImport',
            // 201 with a new table, 200 with rows added to one.
            'status'      => array(201, 200),
            'summary'     => 'Import rows into a workflow table',
            'description' => 'Brings the rows of a file or of a table inside a note into a workflow table. Source: file_id (needs files:read too) or note_id with note_table (a note the owner reads). Its first row names the columns; at most ' . $limits['columns'] . ' columns and ' . $limits['rows'] . ' rows. Target: table_id (a table the owner may change) or name (a new table). A refused row is reported (line counts the header as 1), the others are written. A dry run writes nothing. No rows or no column to fill: 422 validation_failed (no_rows, map_empty).',
            'details'     => 'As the Data screen does. Files: CSV, Excel (xlsx, xls) or OpenDocument; only the files GET /files lists are reached. encoding names the character set of a CSV file whose letters come out wrong, and the answer the one it was read in. note_table is the table\'s number in the note counted from 0. Into a table, source columns are paired with its columns by name, case and spaces aside, a formula column never; Price (EUR), as a download heads a money column, is the money column Price in EUR and no other currency\'s. map pairs them instead (source column name => column id, 0 leaving it out). A new table gets a column per source column in the type its values suggest, amounts under Price (EUR) making a money column Price in EUR; types names another (source column name => text, number, money, date, status, checkbox or list, a list read one item a line, or split at a comma and a space when the value has no line break, or empty to leave it out). Rows are checked as POST /workspace/tables/{id}/rows checks them; no workspace.wtable.row.* event is sent. The dry run tells the columns it would make or fill, the source columns left out (unmatched, with the reason when a currency differs), the rows it would add and every row refused.' . $errors,
            'params'      => array(
                array('name' => 'file_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'A file of the site to read: csv, xlsx, xlsm, xls or ods.'),
                ws_api_file_set_param('body', ' Goes with file_id.'),
                array('name' => 'note_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'A note holding the table to read, instead of a file.'),
                array('name' => 'note_table', 'in' => 'body', 'type' => 'int', 'min' => 0, 'default' => 0, 'description' => 'Which table of the note, counted from 0.'),
                array('name' => 'table_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The table the rows are added to.'),
                array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => $limits['name'], 'description' => 'The name of a new table made from the source, instead of table_id.'),
                array('name' => 'map', 'in' => 'body', 'type' => 'object', 'description' => 'With table_id: source column name => column id (0 leaves it out). Left out, columns pair by name.'),
                array('name' => 'types', 'in' => 'body', 'type' => 'object', 'description' => 'With name: source column name => the new column\'s type (text, number, money, date, status, checkbox; empty leaves it out). Left out, each type is guessed from the values.'),
            ),
        ),

        array(
            'id'           => 'workspace.tables.update',
            'method'       => 'POST',
            'also_accepts' => array('PATCH'),
            'path'         => '/workspace/tables/{id}',
            'scope'        => 'workspace:write',
            'handler'      => 'ws_api_wtables_update',
            'dry_run'      => true,
            'returns'      => 'WorkspaceTable',
            'summary'      => 'Rename a workflow table',
            'description'  => 'Changes only the fields sent, on a table the owner may change (access owner or edit); a table shared with them at view is refused with 403.' . $errors,
            'params'       => array_merge(array($id), $table_fields),
        ),

        // Where a table belongs (wtable_channel.php). The move changes at once
        // who reaches the table, so it is the person's own as sharing is: a
        // team devices session only, no MCP tool, refused to an assistant.
        array(
            'id'          => 'workspace.tables.home',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/home',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtables_home',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTable',
            'summary'     => 'Move a workflow table into a channel or out of it',
            'description' => 'Gives a table another home: channel_id a public or private channel the owner may write in, or 0 for the owner\'s own tables. Only whoever has access owner moves it: the owner of a person\'s table, whoever may manage the channel of a channel\'s table (403 for anybody else). In a channel the table keeps who made it in owner_id and the channel\'s rights answer who reaches it; taken out, it becomes the table of the person who takes it. Its columns, rows and shares stay. The home it has already answers 200 and changes nothing; a channel the owner may not write in answers 422 validation_failed (channel_unwritable), a home holding ' . $limits['tables'] . ' tables 409 too_many_tables. From a team devices session only (a Bearer token from POST /auth/login): an application key and an OAuth connection are refused with 403 forbidden, and this is no MCP tool.',
            'params'      => array($id, array('name' => 'channel_id', 'in' => 'body', 'type' => 'int', 'min' => 0, 'required' => true, 'description' => 'The channel to move the table into, or 0 for the owner\'s own tables.')),
        ),

        array(
            'id'          => 'workspace.tables.delete',
            'method'      => 'DELETE',
            'path'        => '/workspace/tables/{id}',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtables_delete',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTable',
            'summary'     => 'Delete a workflow table',
            'description' => 'Deletes a table of the owner\'s own with its columns, rows and shares; the answer is the table as it was. It goes to the bin for the days the site\'s Recycle Bin keeps (30 unless changed), where its owner restores it whole with POST /workspace/deleted-tables/{id}/restore; then it is deleted for good. Only its owner may (403 for a person it is shared with); a channel\'s table is deleted and restored by whoever may manage the channel. It takes a whole table out of everybody\'s reach, so it is no MCP tool. POST /workspace/tables/{id}/delete does the same for servers that refuse DELETE.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.tables.delete_post',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/delete',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtables_delete',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTable',
            'summary'     => 'Delete a workflow table, addressed as a POST',
            'description' => 'The same as DELETE /workspace/tables/{id}, for clients and servers that cannot send DELETE.',
            'params'      => array($id),
        ),

        // The bin of tables (wtable_bin.php): the owner's alone, and like the
        // delete no MCP tool.
        array(
            'id'          => 'workspace.tables.deleted',
            'method'      => 'GET',
            'path'        => '/workspace/deleted-tables',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_wtables_deleted',
            'mcp'         => false,
            'returns'     => array('list' => 'WorkspaceDeletedTable'),
            'summary'     => 'Deleted workflow tables',
            'description' => 'The tables of the owner of the application in the bin, and those of the channels they may manage, the latest deleted first: deleted_at says when, expires_at when it is deleted for good. Nobody reaches a deleted table, its shares included, until it is restored.',
            'params'      => array(),
        ),

        array(
            'id'          => 'workspace.tables.restore',
            'method'      => 'POST',
            'path'        => '/workspace/deleted-tables/{id}/restore',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtables_restore',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTable',
            'summary'     => 'Restore a deleted workflow table',
            'description' => 'Brings a table of the owner\'s own back from the bin whole, with its columns, rows and shares; the answer is the table. A person keeps at most ' . $limits['tables'] . ' tables: a restore past that is refused with 409 too_many_tables.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.tables.export',
            'method'      => 'GET',
            'path'        => '/workspace/tables/{id}/export',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_wtables_export',
            'binary'      => true,
            'mcp'         => false,
            'summary'     => 'Download a workflow table as Excel or CSV',
            'description' => 'A table the owner reaches as a file, as its own bytes rather than JSON, as Download on the table\'s screen gives it: xlsx, one sheet with a bold heading row, or csv, UTF-8 with a byte order mark and every cell quoted. Each cell as the screen shows it (a person by name, a status by its label); money as a figure, its currency in the heading; a date as a date (ISO in CSV). Content-Disposition carries the file\'s name.'
                . ' With where, only the rows meeting its conditions, joined by join; with sort, in that column\'s order (dir), as GET /workspace/tables/{id}/rows takes them. A table not reached: 404; an unfit query: 422.',
            'params'      => array(
                $id,
                array('name' => 'format', 'in' => 'query', 'type' => 'enum', 'values' => ws_wtable_export_formats(), 'default' => 'xlsx', 'description' => 'xlsx: an Excel workbook; csv: comma-separated text.'),
                $query_where,
                $query_join,
                $query_sort,
                $query_dir,
            ),
        ),

        array(
            'id'          => 'workspace.table_columns.create',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/columns',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_columns_create',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTableColumn',
            'status'      => 201,
            'summary'     => 'Add a column to a workflow table',
            'description' => 'Adds a column at the end of a table the owner may change. Its type is fixed once made. A table has at most ' . $limits['columns'] . ' columns: one more is refused with 409 too_many_columns.' . $errors,
            'params'      => array($id, array_merge($column_fields[0], array('required' => true)), array('name' => 'type', 'in' => 'body', 'type' => 'enum', 'values' => array_keys(ws_wtable_column_types()), 'required' => true, 'description' => 'What the column holds; fixed once made.'), $column_fields[1]),
        ),

        array(
            'id'           => 'workspace.table_columns.update',
            'method'       => 'POST',
            'also_accepts' => array('PATCH'),
            'path'         => '/workspace/tables/{id}/columns/{column_id}',
            'scope'        => 'workspace:write',
            'handler'      => 'ws_api_wtable_columns_update',
            'dry_run'      => true,
            'returns'      => 'WorkspaceTableColumn',
            'summary'      => 'Change a column of a workflow table',
            'description'  => 'Renames a column, changes its options or moves it (position); its type stays (type_fixed). A rename is written into every formula of the table that names the column (the dry run lists them in formulas, by id). A name that would make a formula work out something else is refused with 409 name_changes_formula, one that would make a formula longer than ' . $limits['formula'] . ' characters with 409 name_formula_too_long, both naming the formula columns. A refused value answers 422 validation_failed naming the field.',
            'details'      => 'position: 1 for the first, a number past the end for the last, as "Move left" and "Move right" of the Data screen move it. choices: taking away a choice that rows hold, deleted rows included, is 409 choices_held with its key and count until choice_targets says which choice they take; the rows, and the conditions of flows, rollups and Data widgets that name it, follow. The dry run gives the number of rows in cells, and in flows_left and pages_left what names a choice that no row holds. A choice given another label under its key is not taken away. Record kinds: cells already written that the new options no longer take are kept until their row is next written. A rename reaches formulas as a spreadsheet does. name_changes_formula: another column has the name, or it would take a figure the formula holds.' . $errors,
            'params'       => array_merge(array($id, $column_id), $column_fields, array(
                array('name' => 'position', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'Where the column stands among the table\'s columns, counted from 1; the others close up around it. Cells and formulas stay: they name columns by id and name.'),
                array('name' => 'choice_targets', 'in' => 'body', 'type' => 'object', 'description' => 'For status choices left out of options that rows hold: the key of each => the key of the choice its rows take, null to leave them empty.'),
                array('name' => 'run_values', 'in' => 'body', 'type' => 'bool', 'description' => 'With options that convert the cells (a money column\'s decimals, a choice taken away): as run_values of POST /workspace/tables/{id}/columns/{column_id}/type.'),
            )),
        ),

        array(
            'id'          => 'workspace.table_columns.retype',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/columns/{column_id}/type',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_columns_retype',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTableColumn',
            'summary'     => 'Change the type of a workflow table column',
            'description' => 'Changes a column\'s type: text, number, money, date, list and checkbox turn into one another. Every cell, of binned rows too, is converted and checked as a write of the new type. While any cell does not convert nothing changes: 422 validation_failed, field type, listing each such cell by row number and code; the dry run answers the same. Other types (person, status, record link, formula) and the same type: 422 too. A converted row\'s revision moves on. Flows that name the column convert with it.',
            'details'     => 'As ALTER ... MODIFY does; a list of texts turns into a list of numbers and back. A text is read the site\'s way (a number, an amount, a date, a tick word or 1/0, one list item a line), a number or an amount turns into its text, a ticked box into 1, a list of one item into that item. decimals_lost: the new column keeps fewer decimals; time_lost: a date without a time would drop one; digits_lost: a text such as 0532… or +90… would lose its first sign as a number; currency_other: an amount names another currency than the column\'s. Money given no currency takes the one every amount names. Rollups whose conditions read the column get their values in the new type. No workspace.wtable.row.* event is sent. Codes: no_conversion, list_many, decimals_lost, time_lost or the cell check\'s. Flows: a condition on the column and a value a box writes into it are converted in the draft and the published version; one that does not convert is 422, field type, and a value known only as the flow runs is 422, field run_values, until run_values is true. No right on the flow is asked, since what it does stays the same; detail.flows and detail.run_values of the dry run list each flow with id and name, a flow the owner does not reach only counted (flows_closed, run_values_closed), and the box and what was typed only for a flow they may change. Each flow converted leaves a line in the Site Log. Pages: the Filter of a Data widget that reads the column is converted with it, and one that does not convert is 422, field type; detail.pages of the dry run lists the pages with id and name, those the owner may not open in the panel only counted (pages_closed), and a refusal says that somebody who edits the site\'s pages has to look at them.' . $errors,
            'params'      => array($id, $column_id,
                array('name' => 'type', 'in' => 'body', 'type' => 'enum', 'values' => ws_wtable_retype_types(), 'required' => true, 'description' => 'The new type.'),
                array('name' => 'options', 'in' => 'body', 'type' => 'object', 'description' => 'The new type\'s options, as POST /workspace/tables/{id}/columns takes them (number and money decimals, money currency, date time, list of). Left out, the type\'s defaults.'),
                array('name' => 'run_values', 'in' => 'body', 'type' => 'bool', 'description' => 'True goes on although flows compare the column with, write into it or read from it a value known only as they run, which cannot be converted: look at those flows afterwards. Left out, the change is refused while there is one.')),
        ),

        array(
            'id'          => 'workspace.table_columns.delete',
            'method'      => 'DELETE',
            'path'        => '/workspace/tables/{id}/columns/{column_id}',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_columns_delete',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTableColumn',
            'summary'     => 'Delete a column of a workflow table',
            'description' => 'Deletes a column of a table the owner may change; the answer is the column as it was. Its cells are no longer read and go when each row is next written; a column id is never given again. It cannot be undone, so it is no MCP tool. POST /workspace/tables/{id}/columns/{column_id}/delete does the same for servers that refuse DELETE.',
            'params'      => array($id, $column_id),
        ),

        array(
            'id'          => 'workspace.table_columns.delete_post',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/columns/{column_id}/delete',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_columns_delete',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTableColumn',
            'summary'     => 'Delete a column of a workflow table, addressed as a POST',
            'description' => 'The same as DELETE /workspace/tables/{id}/columns/{column_id}, for clients and servers that cannot send DELETE.',
            'params'      => array($id, $column_id),
        ),

        array(
            'id'          => 'workspace.table_rows.list',
            'method'      => 'GET',
            'path'        => '/workspace/tables/{id}/rows',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_wtable_rows_list',
            'returns'     => array('list' => 'WorkspaceTableRow'),
            'summary'     => 'The rows of a workflow table',
            'description' => 'The rows of a table the owner reaches, in their order, cells by column id (money in minor units; a formula, lookup or rollup cell worked out on read). A formula\'s error is in formula_errors by column id (ref, cycle and the like), its cell null.'
                . ' With where, only the rows meeting its conditions, joined by join (all or any); with sort, sorted by that column (dir asc or desc), empty cells last. total is then the count of the rows kept, and the cursor pages through them: keep the same where and sort while paging.',
            'details'     => $cells,
            'params'      => array(
                $id,
                array('name' => 'limit', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 250, 'default' => 100),
                array('name' => 'cursor', 'in' => 'query', 'type' => 'string', 'max_length' => 200),
                $query_where,
                $query_join,
                $query_sort,
                $query_dir,
                array('name' => 'key', 'in' => 'query', 'type' => 'string', 'max_length' => 2000,
                    'description' => 'The value of the table\'s key column (a column whose options hold key: true, filled in and different on every row): the list holds the one row with that key, or none. A text key is matched without case, a number key by its value. A table without a key column answers 422.'),
            ),
        ),

        array(
            'id'          => 'workspace.table_rows.get',
            'method'      => 'GET',
            'path'        => '/workspace/tables/{id}/rows/{row_id}',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_wtable_rows_get',
            'returns'     => 'WorkspaceTableRow',
            'summary'     => 'One row of a workflow table',
            'description' => 'A row of a table the owner reaches, with its revision, the number a change sends back.',
            'params'      => array($id, $row_id),
        ),

        array(
            'id'          => 'workspace.table_rows.create',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/rows',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_rows_create',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTableRow',
            'status'      => 201,
            'summary'     => 'Add a row to a workflow table',
            'description' => 'Adds a row at the end of a table the owner may change. A table has at most ' . $limits['rows'] . ' rows: one more is refused with 409 too_many_rows. Cells refused answer 422 with field cells.<column id> and each column\'s reason in the message (not_number, not_minor_units, not_date, not_status, not_row, row_not_found, row_table_unread, unknown_column, computed and the like).',
            'params'      => array($id, array('name' => 'cells', 'in' => 'body', 'type' => 'object', 'description' => $cells)),
        ),

        array(
            'id'           => 'workspace.table_rows.update',
            'method'       => 'POST',
            'also_accepts' => array('PATCH'),
            'path'         => '/workspace/tables/{id}/rows/{row_id}',
            'scope'        => 'workspace:write',
            'handler'      => 'ws_api_wtable_rows_update',
            'dry_run'      => true,
            'returns'      => 'WorkspaceTableRow',
            'summary'      => 'Change a row of a workflow table',
            'description'  => 'Writes the cells sent over what the row has; the others stay. revision is the one the row was read at: a row changed since is refused with 409 changed_meanwhile, its revision now in the message. Cells refused answer 422 as on a new row.',
            'params'       => array(
                $id,
                $row_id,
                array('name' => 'revision', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The revision the row was read at.'),
                array('name' => 'cells', 'in' => 'body', 'type' => 'object', 'required' => true, 'description' => $cells),
            ),
        ),

        array(
            'id'          => 'workspace.table_rows.move',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/rows/{row_id}/move',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_rows_move',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTableRow',
            'summary'     => 'Move a row of a workflow table',
            'description' => 'Puts a row at another place; the rows between move one place to make room. Its revision stays, its cells being what they were.',
            'params'      => array($id, $row_id, array('name' => 'position', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The place it goes to, 1 the first; past the end it goes last.')),
        ),

        array(
            'id'          => 'workspace.table_rows.delete',
            'method'      => 'DELETE',
            'path'        => '/workspace/tables/{id}/rows/{row_id}',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_rows_delete',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTableRow',
            'summary'     => 'Delete a row of a workflow table',
            'description' => 'Deletes a row of a table the owner may change; the answer is the row as it was, and the rows after it move up one. The row goes to the table\'s bin: POST /workspace/tables/{id}/deleted-rows/{bin_id}/restore brings it back. With revision, a row changed since is refused with 409 changed_meanwhile. Row link cells of other rows that point at it are emptied, and a restore does not bring them back; the dry run\'s links_cleared tells how many rows that would change.',
            'details'     => 'The bin keeps the row for the days the site\'s Recycle Bin keeps (30 unless changed); GET /workspace/tables/{id}/deleted-rows lists it. POST /workspace/tables/{id}/rows/{row_id}/delete does the same for servers that refuse DELETE.',
            'params'      => array($id, $row_id, array('name' => 'revision', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'The revision the row was read at: deleted only when it is still the row\'s.')),
        ),

        array(
            'id'          => 'workspace.table_rows.delete_post',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/rows/{row_id}/delete',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_rows_delete',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTableRow',
            'summary'     => 'Delete a row of a workflow table, addressed as a POST',
            'description' => 'The same as DELETE /workspace/tables/{id}/rows/{row_id}, for clients and servers that cannot send DELETE.',
            'params'      => array($id, $row_id, array('name' => 'revision', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'The revision the row was read at.')),
        ),

        // The table's bin of rows (wtable_bin.php): whoever may change the
        // table sees it and restores a row, as they delete one.
        array(
            'id'          => 'workspace.table_rows.deleted',
            'method'      => 'GET',
            'path'        => '/workspace/tables/{id}/deleted-rows',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_wtable_rows_deleted',
            'returns'     => array('list' => 'WorkspaceTableBinRow'),
            'summary'     => 'Deleted rows of a workflow table',
            'description' => 'The rows of a table the owner may change that are in its bin, the latest deleted first, 200 a page: bin_id names the entry, id the row\'s id when it was deleted, deleted_by and deleted_at who and when, expires_at when it is deleted for good. A table shared with them at view is refused with 403.',
            'params'      => array($id, array('name' => 'cursor', 'in' => 'query', 'type' => 'string', 'max_length' => 200, 'description' => 'next_cursor from the previous page.')),
        ),

        array(
            'id'          => 'workspace.table_rows.restore',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/deleted-rows/{bin_id}/restore',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_rows_restore',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTableRow',
            'summary'     => 'Restore a deleted row of a workflow table',
            'description' => 'Brings a row back from the table\'s bin at the end of the table, with its cells and its links to site records; the answer is the row. It keeps its id, unless another row was given that id meanwhile: then it has a new one. A full table refuses it with 409 too_many_rows.',
            'params'      => array($id, array('name' => 'bin_id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true)),
        ),

        // Deleting a binned row for good cannot be undone: the person's own,
        // from a device, and no MCP tool.
        array(
            'id'          => 'workspace.table_rows.purge',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/deleted-rows/{bin_id}/delete',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_rows_purge',
            'dry_run' => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTableBinRow',
            'summary'     => 'Delete a deleted row of a workflow table for good',
            'description' => 'Takes a row out of the table\'s bin before its days are up, as the bin\'s Delete for good button does; the answer is the row as the bin held it. It cannot be undone, so only the person, signed in on a device, may do it: an application key gets 403, and no MCP tool does it. Whoever may change the table may; a table shared with them at view is refused with 403, a row not in its bin with 404.',
            'params'      => array($id, array('name' => 'bin_id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true)),
        ),

        // A draft flow made from a table's rows (wtable_flow.php), as the
        // table's Make a flow window does.
        array(
            'id'          => 'workspace.tables.flow',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/flow',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_flow',
            'dry_run' => true,
            'returns'     => array('flow' => 'WorkspaceFlow?', 'tasks' => 'integer', 'notes' => 'string[]'),
            'status'      => 201,
            'summary'     => 'Make a draft flow from a workflow table',
            'description' => 'Compiles the table\'s rows once into a new draft flow of the owner\'s, named after the table: a Started by hand box, then a task box for each row whose step cell is not empty, in row order. A column of the wrong type, or one named twice, is left out. Whoever reads the table and builds flows (team staff) may: others get 403, a table they do not reach 404. A draft never runs: the person publishes it on the canvas. tasks counts the task boxes, notes what the rows could not give. A dry run answers tasks and notes, flow null.',
            'details'     => 'person: the task\'s assignee when they are a member. after: the row number the step comes after.',
            'params'      => array(
                $id,
                array('name' => 'step', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The text column that names each step.'),
                array('name' => 'person', 'in' => 'body', 'type' => 'int', 'min' => 0, 'description' => 'The person column of the assignee; 0 or left out for none.'),
                array('name' => 'days', 'in' => 'body', 'type' => 'int', 'min' => 0, 'description' => 'The number column of the days each task takes.'),
                array('name' => 'after', 'in' => 'body', 'type' => 'int', 'min' => 0, 'description' => 'The number column of the row each step comes after.'),
            ),
        ),

        // The shares of a table (wtable_shares.php). Sharing widens who reads
        // a table, so the writes are the person's own: from their team devices
        // session only, offered to no MCP client as tools, and refused to the
        // application an assistant works through. Reading them stays a tool.
        array(
            'id'          => 'workspace.table_shares.list',
            'method'      => 'GET',
            'path'        => '/workspace/tables/{id}/shares',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_wtable_shares_list',
            'returns'     => array('list' => 'WorkspaceTableShare'),
            'summary'     => 'Whom a workflow table is shared with',
            'description' => 'The people and channels a table the owner reaches is shared with, oldest first. target_type is user (target_id a user id) or channel. effective_level is what the share gives now: a person who left the team gets \'\'. A channel the owner does not read is left out, but for the table\'s owner, who sees it without a name.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.table_shares.set',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/shares',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_shares_set',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTableShare',
            'status'      => array(201, 200),
            'summary'     => 'Share a workflow table',
            'description' => 'Shares a table of the owner\'s own with a colleague (view or edit) or a channel they read, public or private (view only; not the channel a channel\'s table belongs to, 422 channel_is_home), or changes the level of the share made before with the same one (200; a new share answers 201). Only the table\'s owner shares it, administrators included in the refusal (403). Sharing widens who reads the table, so only a team devices session (a Bearer token from POST /auth/login) may share; an application key and an OAuth connection are refused with 403 forbidden, and this is no MCP tool. A person newly shared with is told in their bell (inbox kind wtable_shared). A table shared in a public channel announces its rows\' changes (workspace.wtable.row.*). At most ' . WS_WTABLE_MAX_SHARES . ' shares a table: one more is refused with 409 too_many_shares.',
            'params'      => array(
                $id,
                array('name' => 'target_type', 'in' => 'body', 'type' => 'enum', 'values' => array('user', 'channel'), 'required' => true, 'description' => 'user for a colleague, channel for a channel.'),
                array('name' => 'target_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The user id, or the channel id.'),
                array('name' => 'level', 'in' => 'body', 'type' => 'enum', 'values' => array('view', 'edit'), 'default' => 'view', 'description' => 'view or edit for a person; a channel is shared at view.'),
            ),
        ),

        array(
            'id'          => 'workspace.table_shares.delete',
            'method'      => 'DELETE',
            'path'        => '/workspace/tables/{id}/shares/{share_id}',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_shares_delete',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTableShare',
            'summary'     => 'Take a share of a workflow table back',
            'description' => 'Takes a share of a table of the owner\'s own back; the answer is the share as it was. Only the table\'s owner may (403 for anybody else); a share that is not there is a 404. From a team devices session only, as sharing is: an application key and an OAuth connection are refused with 403 forbidden, and this is no MCP tool. POST /workspace/tables/{id}/shares/{share_id}/delete does the same for servers that refuse DELETE.',
            'params'      => array($id, $share_id),
        ),

        array(
            'id'          => 'workspace.table_shares.delete_post',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/shares/{share_id}/delete',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_shares_delete',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTableShare',
            'summary'     => 'Take a share of a workflow table back, addressed as a POST',
            'description' => 'The same as DELETE /workspace/tables/{id}/shares/{share_id}, for clients and servers that cannot send DELETE.',
            'params'      => array($id, $share_id),
        ),

        // A table's site access (includes/fn/data_site.php): who on the site
        // may view, add, update and delete its rows, and the rules of its
        // columns, as the Share window's Site access tab sets them. Opening a
        // table to the site widens who reads it further than a share does,
        // so the save is the person's own as sharing is: no MCP tool. The
        // read is one, for whoever manages the table.
        array(
            'id'          => 'workspace.tables.site_access',
            'method'      => 'GET',
            'path'        => '/workspace/tables/{id}/site-access',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_wtable_site_access_get',
            'returns'     => 'WorkspaceTableSiteAccess',
            'summary'     => 'Who on the site may use a workflow table',
            'description' => 'A table\'s site access, as its Share window\'s Site access tab shows it: for view, add, update and delete the level (nobody, named, members, everyone), the user ids named for an action at named, and the rules of its columns. A table starts closed: every level nobody. Only whoever manages the table may read it (403 for anybody else, 404 for a table the owner does not reach).',
            'details'     => 'members: every signed-in member; everyone: also visitors not signed in, on view and add only. columns: the column ids the site reads; write: the ones it writes; fixed: column id => a value, now or elapsed, set on a row the site adds; checks: column id => min, max, max_length, pattern, one_of; limits: rows_per_member, adds_per_day, rows (0 is no limit).',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.tables.site_access_set',
            'method'      => 'POST',
            'path'        => '/workspace/tables/{id}/site-access',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_wtable_site_access_set',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTableSiteAccess',
            'summary'     => 'Set who on the site may use a workflow table',
            'description' => 'Replaces a table\'s site access as the Site access tab\'s Save does: a rule left out is cleared (captcha too), events keep what is stored. Only whoever manages the table may (403), with the table\'s revision as GET /workspace/tables/{id}/site-access answers it (409 revision_missing when the table changed since). A level or rule that cannot be stored answers 422 validation_failed naming it (view, people.add, columns.4, fixed.4, checks.4, limits): only text, number, money, date, status, checkbox and list columns open, a formula to read only; a fixed value not on a column the site writes, now on a date, elapsed on a number; checks only on a written column; at most ' . PG_DATA_SITE_PEOPLE_MAX . ' people an action; rows at most ' . PG_DATA_SITE_ROWS_MAX . '; captcha only while add is everyone and the site has a captcha provider (Turnstile or hCaptcha with the CAPTCHA switch on), else 422 naming captcha. Opening a table to the site widens who reads it, so only a team devices session (a Bearer token from POST /auth/login) may; an application key and an OAuth connection are refused with 403 forbidden, and this is no MCP tool.',
            'params'      => array(
                $id,
                array('name' => 'revision', 'in' => 'body', 'type' => 'int', 'min' => 0, 'required' => true, 'description' => 'The table\'s revision as it was read.'),
                array('name' => 'view', 'in' => 'body', 'type' => 'enum', 'values' => array_values(pg_data_site_level_keys()), 'required' => true, 'description' => 'Who reads the columns the site sees.'),
                array('name' => 'add', 'in' => 'body', 'type' => 'enum', 'values' => array_values(pg_data_site_level_keys()), 'required' => true, 'description' => 'Who adds rows.'),
                array('name' => 'update', 'in' => 'body', 'type' => 'enum', 'values' => array('nobody', 'named', 'members'), 'required' => true, 'description' => 'Who changes rows: named people every row, a member only the rows they added.'),
                array('name' => 'delete', 'in' => 'body', 'type' => 'enum', 'values' => array('nobody', 'named', 'members'), 'required' => true, 'description' => 'Who deletes rows: named people every row, a member only the rows they added.'),
                array('name' => 'people', 'in' => 'body', 'type' => 'object', 'description' => 'action => a list of user ids, for each action at named; ids of no account are dropped.'),
                array('name' => 'columns', 'in' => 'body', 'type' => 'list', 'of' => 'integer', 'max_items' => 500, 'description' => 'The column ids the site reads.'),
                array('name' => 'write', 'in' => 'body', 'type' => 'list', 'of' => 'integer', 'max_items' => 500, 'description' => 'The column ids the site writes.'),
                array('name' => 'fixed', 'in' => 'body', 'type' => 'object', 'description' => 'column id => the value a row the site adds gets: a constant, now (a date column) or elapsed (a number column, the seconds since the page started).'),
                array('name' => 'checks', 'in' => 'body', 'type' => 'object', 'description' => 'column id => {min, max, max_length, pattern, one_of} of a column the site writes.'),
                array('name' => 'limits', 'in' => 'body', 'type' => 'object', 'description' => '{rows_per_member, adds_per_day, rows}: whole numbers, 0 for no limit.'),
                array('name' => 'captcha', 'in' => 'body', 'type' => 'bool', 'description' => 'Ask a visitor who is not signed in for the captcha of the site\'s forms on every add; off when left out.'),
            ),
        ),
    );
}

/* ---------------------------------------------------------------------------
   Presenters
   --------------------------------------------------------------------------- */

/**
 * A table as the API hands it out; columns only when given (one table).
 *
 * @param array      $table   ws_wtables row with access
 * @param array|null $columns ws_wtable_columns()
 * @param array|null $cards   ws_wtables_cards_live() of the list the table is
 *                            in, read for the one table when not given
 * @return array
 */
function ws_api_wtable_present($table, $columns = null, $cards = null)
{
    $cards = $cards ?? ws_wtables_cards_live(array($table));

    return array(
        'id'          => (int) $table['id'],
        'name'        => (string) $table['name'],
        'description' => (string) ($table['description'] ?? ''),
        'access'      => (string) $table['access'],
        'owner_id'    => (int) $table['user_id'],
        'channel_id'  => (ws_wtable_home($table) !== null) ? (int) $table['channel_id'] : 0,
        'row_count'   => (int) $table['row_count'],
        'revision'    => (int) $table['revision'],
        // Only a card still standing in the table's channel counts.
        'card_message_id' => !empty($cards[(int) $table['id']]) ? (int) $table['card_message_id'] : 0,
        'columns'     => ($columns === null) ? null : array_values(array_map('ws_api_wtable_column_present', $columns)),
        'created_at'  => api_time($table['created_at']),
        'updated_at'  => api_time($table['updated_at']),
    );
}

// What ws_api_wtable_present() returns.
function ws_api_wtable_schema()
{
    return array(
        'id'          => 'integer',
        'name'        => 'string',
        'description' => 'string',
        'access'      => 'string',
        'owner_id'    => 'integer',
        'channel_id'  => 'integer',
        'row_count'   => 'integer',
        'revision'    => 'integer',
        'card_message_id' => 'integer',
        'columns'     => 'WorkspaceTableColumn[]?',
        'created_at'  => 'datetime?',
        'updated_at'  => 'datetime?',
    );
}

/**
 * A column, its options an object (empty for a type that takes none).
 *
 * @param array $column ws_wtable_column_from_row()
 * @return array
 */
function ws_api_wtable_column_present($column)
{
    return array(
        'id'         => (int) $column['id'],
        'table_id'   => (int) $column['table_id'],
        'name'       => (string) $column['name'],
        'type'       => (string) $column['type'],
        'options'    => (object) $column['options'],
        'position'   => (int) $column['position'],
        'created_at' => api_time($column['created_at']),
    );
}

// What ws_api_wtable_column_present() returns.
function ws_api_wtable_column_schema()
{
    return array(
        'id'         => 'integer',
        'table_id'   => 'integer',
        'name'       => 'string',
        'type'       => 'string',
        'options'    => 'object',
        'position'   => 'integer',
        'created_at' => 'datetime?',
    );
}

/**
 * A row as the API hands it out: as the webhook events carry it
 * (ws_wtable_row_present()).
 *
 * @param array $row ws_wtable_row_out()
 * @return array
 */
function ws_api_wtable_row_present($row)
{
    return ws_wtable_row_present($row);
}

/**
 * Rows as the API hands them out, their lookups and rollups worked out for
 * the caller (ws_wtable_joined_fill()): one of a table the owner does not read
 * stays empty, and for Claude one of a table that reaches the owner only
 * through a channel Claude may not be asked in.
 *
 * @param array   $viewer
 * @param array   $columns column id => column
 * @param array[] $rows    ws_wtable_row_out()
 * @return array[]
 */
function ws_api_wtable_rows_present($viewer, $columns, $rows)
{
    $rows = ws_wtable_joined_fill($viewer, $columns, array_values((array) $rows));

    // For such an agent a lookup or rollup of a table it may not reach stays empty.
    if (ws_api_asked_key() !== '') {
        $rows = ws_wtable_joined_reach_clear($viewer, $columns, $rows, ws_api_wtable_claude_channel_test($viewer));
    }

    return array_map('ws_api_wtable_row_present', $rows);
}

/**
 * A row in a table's bin: the row as it was, with its entry.
 *
 * @param array $row ws_wtable_bin_rows()
 * @return array
 */
function ws_api_wtable_bin_row_present($row)
{
    return ws_wtable_row_present($row) + array(
        'bin_id'     => (int) $row['bin_id'],
        'deleted_by' => (int) $row['deleted_by'],
        'deleted_at' => api_time($row['deleted_at']),
        'expires_at' => api_time($row['expires_at']),
    );
}

// What ws_api_wtable_bin_row_present() returns.
function ws_api_wtable_bin_row_schema()
{
    return ws_api_wtable_row_schema() + array(
        'bin_id'     => 'integer',
        'deleted_by' => 'integer',
        'deleted_at' => 'datetime?',
        'expires_at' => 'datetime?',
    );
}

/**
 * A table in the bin, as its owner sees it.
 *
 * @param array $table ws_wtables_binned()
 * @return array
 */
function ws_api_wtable_deleted_present($table)
{
    return array(
        'id'         => (int) $table['id'],
        'name'       => (string) $table['name'],
        'row_count'  => (int) $table['row_count'],
        'deleted_at' => api_time($table['deleted_at']),
        'expires_at' => api_time($table['expires_at']),
    );
}

// What ws_api_wtable_deleted_present() returns.
function ws_api_wtable_deleted_schema()
{
    return array(
        'id'         => 'integer',
        'name'       => 'string',
        'row_count'  => 'integer',
        'deleted_at' => 'datetime?',
        'expires_at' => 'datetime?',
    );
}

// What ws_api_wtable_row_present() returns.
function ws_api_wtable_row_schema()
{
    return array(
        'id'             => 'integer',
        'number'         => 'integer',
        'position'       => 'integer',
        'revision'       => 'integer',
        'cells'          => 'object',
        'formula_errors' => 'object',
        'created_by'     => 'integer',
        'created_at'     => 'datetime?',
        'updated_by'     => 'integer',
        'updated_at'     => 'datetime?',
        'via_message_id' => 'integer',
    );
}

/**
 * What an import did: the table, the rows added and those refused.
 *
 * @return array
 */
function ws_api_wtable_import_schema()
{
    return array(
        'table'         => 'WorkspaceTable',
        'added'         => 'integer',
        'updated'       => 'integer',
        'refused_count' => 'integer',
        'refused'       => 'WorkspaceTableImportRefusal[]',
        'more'          => 'boolean',
        // The character set a CSV file was read in, null for a workbook or a note.
        'encoding'      => 'string?',
    );
}

/**
 * One refused row of an import: its line in the source (the header is 1),
 * the code, and the refused cells by column name.
 *
 * @return array
 */
function ws_api_wtable_import_refusal_schema()
{
    return array(
        'line'   => 'integer',
        'error'  => 'string',
        'errors' => 'object',
    );
}

/**
 * A share of a table: what it was given and what it gives now.
 *
 * @param array $share ws_wtable_shares_list() row
 * @return array
 */
function ws_api_wtable_share_present($share)
{
    return array(
        'id'              => (int) $share['id'],
        'table_id'        => (int) $share['table_id'],
        'target_type'     => (string) $share['target_type'],
        'target_id'       => (int) $share['target_id'],
        'level'           => (string) $share['level'],
        'effective_level' => (string) ($share['gives'] ?? ''),
        'name'            => (string) ($share['name'] ?? ''),
        'created_by'      => (int) $share['created_by'],
        'created_at'      => api_time($share['created_at']),
    );
}

// What ws_api_wtable_share_present() returns.
function ws_api_wtable_share_schema()
{
    return array(
        'id'              => 'integer',
        'table_id'        => 'integer',
        'target_type'     => 'string',
        'target_id'       => 'integer',
        'level'           => 'string',
        'effective_level' => 'string',
        'name'            => 'string',
        'created_by'      => 'integer',
        'created_at'      => 'datetime?',
    );
}

/**
 * A table's site access as the API hands it out (pg_data_site_api_present()).
 *
 * @param array $table ws_wtable() row with site_* and revision
 * @return array
 */
function ws_api_wtable_site_access_present($table)
{
    return pg_data_site_api_present($table, pg_data_site_people_named((int) $table['id']));
}

// What ws_api_wtable_site_access_present() returns.
function ws_api_wtable_site_access_schema()
{
    return array(
        'table_id' => 'integer',
        'revision' => 'integer',
        'view'     => 'string',
        'add'      => 'string',
        'update'   => 'string',
        'delete'   => 'string',
        'people'   => 'object',
        'columns'  => 'integer[]',
        'write'    => 'integer[]',
        'fixed'    => 'object',
        'checks'   => 'object',
        'limits'   => 'object',
        'captcha'  => 'boolean',
        'events'   => 'string[]',
    );
}

/* ---------------------------------------------------------------------------
   Reaching a table
   --------------------------------------------------------------------------- */

/**
 * The tables are there, or the call is answered 503.
 */
function ws_api_wtables_ready()
{
    if (!ws_wtables_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }
}

/**
 * A call that lives in a channel or needs the Workspace is answered 403 while
 * the Workspace is switched off (ws_wtable_api_switch_allows()): Data's
 * tables answer without it, their channel parts do not.
 *
 * @param string $route_id the route's id
 * @param array  $params
 */
function ws_api_wtable_workspace_check($route_id, $params)
{
    if (!ws_wtable_api_switch_allows($route_id, $params, ws_enabled())) {
        api_fail(403, 'forbidden', lang('This needs the Workspace, which is switched off on this site.'));
    }
}

/**
 * Whether the current application reaches a table the owner reads: always,
 * except for the key of an agent held to its requests (ws_api_asked_key())
 * and a table that reaches the owner only through a channel that agent may
 * not be asked in, be it the channel the table belongs to or one it is shared in.
 *
 * @param array $viewer
 * @param array $table with access
 * @return bool
 */
function ws_api_wtable_reachable($viewer, $table)
{
    if (ws_api_asked_key() === '') {
        return true;
    }

    return ws_wtable_reach_through($viewer, $table, ws_api_wtable_claude_channel_test($viewer));
}

/**
 * The test of a channel id for the application Claude works through: the
 * owner reads the channel and Claude may be asked in it.
 *
 * @param array $viewer
 * @return callable channel id => bool
 */
function ws_api_wtable_claude_channel_test($viewer)
{
    return function ($channel_id) use ($viewer) {
        $channel = ws_channel((int) $channel_id);

        return $channel && ws_can_read_channel($viewer, $channel) && ws_api_asked_in_channel($channel);
    };
}

/**
 * A table the owner reaches, with access, or a 404.
 *
 * @param array $viewer
 * @param int   $id
 * @return array
 */
function ws_api_wtable_or_404($viewer, $id)
{
    ws_api_wtables_ready();

    $table = ws_wtable_for($viewer, (int) $id, 'view');

    if (!$table || !ws_api_wtable_reachable($viewer, $table)) {
        api_fail_not_found(lang('Table'));
    }

    return $table;
}

/**
 * A table the owner may change (access owner or edit), or a 404 / 403.
 *
 * @param array $viewer
 * @param int   $id
 * @return array
 */
function ws_api_wtable_writable($viewer, $id)
{
    $table = ws_api_wtable_or_404($viewer, $id);

    if (!ws_wtable_may($table['access'], 'write')) {
        api_fail(403, 'forbidden', lang('This table was shared with you to read only.'));
    }

    return $table;
}

/**
 * The words of a refusal code: the screen's sentence for it with the code
 * after it in brackets, which the route's description lists. A code the
 * screen has no sentence for is named alone.
 *
 * @param string $code
 * @return string
 */
function ws_api_wtable_message($code)
{
    switch ((string) $code) {
        case 'changed_meanwhile':
            return lang('The row was changed meanwhile. Read it again and send its revision.');

        case 'key_taken':
            return lang('Another column is already the key: take the key off it first.');

        case 'key_not_unique':
            return lang('The column cannot be the key while rows are empty in it or repeat a value.');

        case 'choices_held':
            return lang('Rows hold a choice this takes away. Send choice_targets with the key of the choice they take, or null to leave them empty.');

        case 'key_type':
            return lang('Only a text or number column can be the key.');

        case 'name_changes_formula':
            return lang('With this name a formula of the table would work out something else: choose another name.');

        case 'name_formula_too_long':
            return lang(array('string' => 'With this name a formula of the table would be longer than {var:1} characters.', 'vars' => ws_wtable_limits()['formula']));

        // The card's own refusals, in the words of ws_wtable_card_refusal_text().
        case 'card_exists':
            return lang('This table has its card in the channel already.') . ' (card_exists)';

        case 'not_channel_table':
            return lang('Only a channel\'s table has a card in the channel.') . ' (not_channel_table)';
    }

    // The table screen's sentences (wtable_screen.php) cover most codes; its
    // catch-all sentence says nothing a caller could correct.
    $sentence = function_exists('ws_wtable_screen_error_text') ? ws_wtable_screen_error_text((string) $code) : '';

    if (($sentence === '') || ($sentence === lang('That could not be saved.'))) {
        return lang(array('string' => 'Refused: {var:1}.', 'vars' => (string) $code));
    }

    return $sentence . ' (' . (string) $code . ')';
}

/**
 * A refused write, as the API answers it.
 *
 * @param array  $result a ws_wtable_*_check() or write result
 * @param string $what   what a 404 is about, as the person reads it
 */
function ws_api_wtable_refused($result, $what)
{
    $code = (string) $result['error'];
    $field = ((string) ($result['field'] ?? '') !== '') ? (string) $result['field'] : null;

    switch ((int) $result['status']) {
        case 403:
            api_fail(403, 'forbidden', lang('Only the owner of the table may do this.'));
            break;

        case 404:
            api_fail_not_found(($code === 'share_not_found') ? lang('Table share') : $what);
            break;

        case 409:
            $message = ws_api_wtable_message($code);

            if (isset($result['revision'])) {
                $message .= ' ' . lang(array('string' => 'Revision now: {var:1}.', 'vars' => (string) (int) $result['revision']));
            }

            // The rows at fault, by the numbers the table shows.
            if (!empty($result['rows'])) {
                $message .= ' ' . lang(array('string' => 'Rows by number: {var:1} ({var:2} in all).', 'vars' => array(implode(', ', array_map('intval', $result['rows'])), (int) ($result['rows_count'] ?? count($result['rows'])))));
            }

            // The formula columns a rename would change, by name.
            if (!empty($result['formula_names'])) {
                $message .= ' ' . lang(array('string' => 'Formulas: {var:1}.', 'vars' => implode(', ', (array) $result['formula_names'])));
            }

            // The status choices rows still hold, with how many do.
            if (!empty($result['choices'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_choices.php');

                $message .= ' ' . lang(array('string' => 'Choices: {var:1}.', 'vars' => ws_wtable_choices_text($result['choices'], 'key')));
            }

            api_fail(409, $code, $message, $field);
            break;

        case 500:
            api_fail_server();
            break;

        case 503:
            api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
            break;
    }

    if (($code === 'cells_invalid') && !empty($result['errors'])) {
        $parts = array();

        foreach ($result['errors'] as $column_id => $reason) {
            $parts[] = $column_id . ' ' . $reason;
        }

        api_fail_validation(lang(array('string' => 'These cells were refused: {var:1}.', 'vars' => implode(', ', $parts))), 'cells.' . key($result['errors']));
    }

    if (!empty($result['kinds'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_kinds.php');
    }

    // Names that are no record kind, with the kinds there are, by their keys.
    api_fail_validation(ws_api_wtable_message($code) . (empty($result['kinds']) ? '' : ' ' . ws_wtable_kinds_refusal_text($result)), $field);
}

/**
 * The fields sent, of those named; a nullable text sent as null reaches the
 * handler as ''.
 *
 * @param array    $params
 * @param string[] $fields
 * @return array
 */
function ws_api_wtable_input($params, $fields)
{
    $data = array();

    foreach ($fields as $field) {
        if (array_key_exists($field, $params)) {
            $data[$field] = $params[$field];
        }
    }

    return $data;
}

/* ---------------------------------------------------------------------------
   Tables
   --------------------------------------------------------------------------- */

/**
 * The tables of a list that belong to one channel (channel_id), in the
 * list's order. Pure.
 *
 * @param array[] $tables ws_wtables rows
 * @param int     $channel_id
 * @return array[]
 */
function ws_api_wtables_of_channel($tables, $channel_id)
{
    return array_values(array_filter((array) $tables, function ($table) use ($channel_id) {
        return (int) ($table['channel_id'] ?? 0) === (int) $channel_id;
    }));
}

function ws_api_wtables_list($params)
{
    $viewer = ws_api_viewer();

    ws_api_wtables_ready();

    $rows = array();
    $tables = ws_wtables_reached($viewer, (string) ($params['scope'] ?? 'all'));

    // One channel's own tables, read only where the channel is.
    if (!empty($params['channel_id'])) {
        $channel = ws_api_channel_or_404($viewer, (int) $params['channel_id']);
        $tables = ws_api_wtables_of_channel($tables, (int) $channel['id']);
    }

    $cards = ws_wtables_cards_live($tables);

    foreach ($tables as $table) {
        if (ws_api_wtable_reachable($viewer, $table)) {
            $rows[] = ws_api_wtable_present($table, null, $cards);
        }
    }

    api_ok_list($rows, count($rows));
}

function ws_api_wtables_get($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_or_404($viewer, $params['id']);

    api_ok(ws_api_wtable_present($table, ws_wtable_columns((int) $table['id'])));
}

function ws_api_wtables_create($params)
{
    $viewer = ws_api_viewer();

    ws_api_wtables_ready();
    ws_api_wtable_workspace_check('workspace.tables.create', $params);

    $data = ws_api_wtable_input($params, array('name', 'description', 'channel_id'));
    $channel_id = (int) ($data['channel_id'] ?? 0);
    $starter = (string) ($params['starter'] ?? '');
    $samples = ($starter !== '') && !empty($params['samples']);
    $card = !empty($params['card']);

    // A channel's table is read by the channel at once: Claude makes one
    // only where it may be asked.
    if (ws_api_is_claude() && ($channel_id > 0)) {
        ws_api_channel_or_404($viewer, (int) $data['channel_id']);
    }

    // A starter's table takes the starter's name when none is given.
    if (($starter !== '') && (trim((string) ($data['name'] ?? '')) === '')) {
        $data['name'] = ws_wtable_starters()[$starter]['name'];
    }

    if ($card) {
        $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;

        // A channel the owner does not read is refused as one they may not
        // write in, as ws_wtable_create_check() words it.
        if (!is_array($channel) || !ws_can_read_channel($viewer, $channel)) {
            ws_api_wtable_refused(ws_wtable_refusal('channel_unwritable', 'channel_id'), lang('Table'));
        }

        $input = array('name' => (string) ($data['name'] ?? ''), 'description' => (string) ($data['description'] ?? ''), 'starter' => $starter, 'samples' => $samples);
        $checked = ws_wtable_channel_new_check($viewer, $channel, $input);
    } else {
        $checked = ws_wtable_create_check($viewer, $data);
    }

    if (!$checked['ok']) {
        ws_api_wtable_card_refused($checked);
    }

    api_dry_run_stop('created', 'workspace_table', array('name' => $checked['sets']['name'], 'channel_id' => (int) $checked['channel_id'], 'starter' => ($starter !== '') ? $starter : null, 'samples' => $samples, 'card' => $card));

    if ($card) {
        $result = ws_wtable_channel_new($viewer, $channel, $input);
    } elseif ($starter !== '') {
        $result = ws_wtable_starter_create($viewer, $starter, (string) $data['name'], (string) ($data['description'] ?? ''), $samples, $channel_id);
    } else {
        $result = ws_wtable_create($viewer, $data);
    }

    if (!$result['ok']) {
        ws_api_wtable_card_refused($result + array('status' => 422, 'field' => ''));
    }

    $table = ws_api_wtable_or_404($viewer, $result['table_id']);

    api_ok(ws_api_wtable_present($table, ws_wtable_columns((int) $table['id'])), 201);
}

/**
 * POST /workspace/tables/{id}/card: the "Show in the channel" of a channel's
 * table that has no card, as the Data screen's action.
 *
 * @param array $params
 */
function ws_api_wtables_card($params)
{
    $viewer = ws_api_viewer();

    ws_api_wtables_ready();
    ws_api_wtable_workspace_check('workspace.tables.card', $params);

    $table = ws_api_wtable_or_404($viewer, $params['id']);
    $home = ws_wtable_home($table);

    // Claude posts in a channel only where it may be asked.
    if (ws_api_is_claude() && ($home !== null)) {
        ws_api_channel_or_404($viewer, (int) $home['id']);
    }

    $checked = ws_wtable_card_post_check($viewer, $table);

    if (!$checked['ok']) {
        ws_api_wtable_card_refused($checked);
    }

    api_dry_run_stop('created', 'workspace_table_card', array('table_id' => (int) $table['id'], 'channel_id' => (int) $checked['channel']['id']));

    $result = ws_wtable_card_post($viewer, $table);

    if (!$result['ok']) {
        ws_api_wtable_card_refused($result);
    }

    api_ok(ws_api_wtable_present(ws_api_wtable_or_404($viewer, $table['id']), null), 201);
}

/**
 * A refusal of the card's checks: a message the channel refused says why,
 * the rest as the store's refusals answer.
 *
 * @param array $result
 */
function ws_api_wtable_card_refused($result)
{
    if ((string) ($result['error'] ?? '') === 'message_refused') {
        api_fail_validation((string) ($result['message'] ?? lang('You cannot post in that channel.')) . ' (message_refused)', 'card');
    }

    ws_api_wtable_refused($result, lang('Table'));
}

/**
 * The table of a site file the application may read (one GET /files
 * lists), read as the panel reads an upload, or the API's refusal.
 *
 * @param int    $file_id
 * @param int    $max      lines to keep, header included
 * @param string $encoding the set to read a CSV file in, '' to find it
 * @return array ws_wtable_import_file_table()
 */
function ws_api_wtable_import_file($file_id, $max, $encoding = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');

    api_require_scope('files:read');

    $row = api_row(api_file_select() . " WHERE files.id = '" . (int) $file_id . "' AND " . api_files_public_clause() . " LIMIT 1");
    $name = pg_basename((string) ($row['name'] ?? ''));
    // Through the local copy: the bytes may be kept in object storage.
    $path = ($row === null) ? '' : pg_file_local_copy((int) $file_id);

    if (($row === null) || ($name === '') || ($path === '') || !is_file($path)) {
        api_fail_not_found(lang('File'));
    }

    if ((int) filesize($path) > (int) pg_upload_limits()['file_max']) {
        api_fail_validation(lang('The file is larger than an upload may be.'), 'file_id');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

    return ws_wtable_import_file_table($path, $name, $max, 0, $encoding);
}

/**
 * The pairing an import's map asks for, checked: source index => column id
 * by source column name, each table column taken by one source at most
 * (two would show one in the dry run and write the other); a column id 0
 * leaves the source out. Pure but for lang().
 *
 * @param string[] $names
 * @param array    $columns column id => column
 * @param array    $map     source column name => column id
 * @return array ok, pairs (source index => column id), message
 */
function ws_api_wtable_import_pairs($names, $columns, $map)
{
    $fail = function ($message) {
        return array('ok' => false, 'pairs' => array(), 'message' => $message);
    };
    $pairs = array();

    foreach ((array) $map as $source => $column_id) {
        $index = array_search((string) $source, array_map('strval', (array) $names), true);

        if ($index === false) {
            return $fail(lang(array('string' => 'The source has no column {var:1}.', 'vars' => (string) $source)));
        }

        if (!is_int($column_id) && !(is_string($column_id) && ctype_digit($column_id))) {
            return $fail(lang(array('string' => 'Refused: {var:1}.', 'vars' => 'column_id')));
        }

        if ((int) $column_id === 0) {
            continue;
        }

        if (!isset($columns[(int) $column_id]) || !ws_wtable_type_stores((string) $columns[(int) $column_id]['type'])) {
            return $fail(lang(array('string' => 'Refused: {var:1}.', 'vars' => 'unknown_column ' . (int) $column_id)));
        }

        if (in_array((int) $column_id, $pairs, true)) {
            return $fail(lang(array('string' => 'Refused: {var:1}.', 'vars' => 'column_mapped_twice ' . (int) $column_id)));
        }

        $pairs[(int) $index] = (int) $column_id;
    }

    return array('ok' => true, 'pairs' => $pairs, 'message' => '');
}

/**
 * The pairing asked for: source index => column id from map (by source
 * column name, ws_api_wtable_import_pairs()), else the columns matched by
 * name.
 *
 * @param string[]   $names
 * @param array      $columns
 * @param array|null $map source column name => column id
 * @return array source index => column id
 */
function ws_api_wtable_import_map($names, $columns, $map)
{
    if (!is_array($map)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

        return ws_wtable_import_match($names, $columns)['map'];
    }

    $pairs = ws_api_wtable_import_pairs($names, $columns, $map);

    if (!$pairs['ok']) {
        api_fail_validation($pairs['message'], 'map');
    }

    return $pairs['pairs'];
}

/**
 * The source columns pairing by name leaves out, as the dry run tells them.
 * Pure but for lang().
 *
 * @param string[] $names
 * @param array    $match ws_wtable_import_match()
 * @return array list of source, reason ('' when no column has the name)
 */
function ws_api_wtable_import_left_out($names, $match)
{
    $left_out = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

    foreach (array_diff_key(array_values((array) $names), $match['map']) as $index => $name) {
        $left_out[] = array(
            'source' => (string) $name,
            'reason' => isset($match['reasons'][$index]) ? ws_wtable_import_reason_text($match['reasons'][$index]) : '',
        );
    }

    return $left_out;
}

/**
 * What is wrong with a new table's types, '' when nothing: each names a
 * source column (a name of digits arrives from JSON as an integer key, so
 * names are compared as text) and a type an import makes, or '' to leave
 * the column out. Pure but for lang().
 *
 * @param string[] $names
 * @param array    $types source column name => type
 * @return string
 */
function ws_api_wtable_import_types_refusal($names, $types)
{
    $names = array_map('strval', (array) $names);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

    foreach ((array) $types as $source => $type) {
        if (!in_array((string) $source, $names, true)) {
            return lang(array('string' => 'The source has no column {var:1}.', 'vars' => (string) $source));
        }

        if (!is_string($type) || (($type !== '') && !in_array($type, ws_wtable_import_types(), true))) {
            return ws_api_wtable_message('type_unknown');
        }
    }

    return '';
}

function ws_api_wtables_import($params)
{
    $viewer = ws_api_viewer();

    ws_api_wtables_ready();
    ws_api_wtable_workspace_check('workspace.tables.import', $params);

    $file_id = (int) ($params['file_id'] ?? 0);
    $note_id = (int) ($params['note_id'] ?? 0);
    $table_id = (int) ($params['table_id'] ?? 0);
    $name = trim((string) ($params['name'] ?? ''));

    if (($file_id > 0) === ($note_id > 0)) {
        api_fail_validation(lang('Send file_id or note_id, one of them.'), 'file_id');
    }

    if (($table_id > 0) === ($name !== '')) {
        api_fail_validation(lang('Send table_id or name, one of them.'), 'table_id');
    }

    if (($table_id > 0) && isset($params['types'])) {
        api_fail_validation(lang('types goes with name, a new table.'), 'types');
    }

    if (($name !== '') && isset($params['map'])) {
        api_fail_validation(lang('map goes with table_id, an existing table.'), 'map');
    }

    if (($note_id > 0) && isset($params['encoding'])) {
        api_fail_validation(lang('encoding goes with file_id, a file.'), 'encoding');
    }

    $encoding = ws_api_file_set_picked($params);
    $table = ($table_id > 0) ? ws_api_wtable_writable($viewer, $table_id) : null;
    $limits = ws_wtable_limits();

    if ($file_id > 0) {
        $read = ws_api_wtable_import_file($file_id, $limits['rows'] + 1, $encoding);
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

        ws_api_note_or_404($viewer, $note_id);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

        $read = ws_wtable_import_note_read($viewer, $note_id, (int) ($params['note_table'] ?? 0), $limits['rows'] + 1);
    }

    if (!$read['ok']) {
        $field = (($read['set']['error'] ?? '') === 'letters') ? 'encoding' : 'file_id';
        api_fail_validation($read['error'], ($file_id > 0) ? $field : 'note_table');
    }

    if (count($read['table']) < 2) {
        api_fail_validation(ws_api_wtable_message('no_rows'), 'rows');
    }

    if (count($read['table'][0]) > $limits['columns']) {
        api_fail(409, 'too_many_columns', ws_api_wtable_message('too_many_columns'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

    $names = ws_wtable_import_names($read['table'][0]);
    $kept = array('names' => $names, 'rows' => array_slice($read['table'], 1));

    $left_out = array();

    if ($table !== null) {
        if (!isset($params['map'])) {
            $left_out = ws_api_wtable_import_left_out($names, ws_wtable_import_match($names, ws_wtable_columns((int) $table['id'])));
        }

        $choice = array('map' => ws_api_wtable_import_map($names, ws_wtable_columns((int) $table['id']), isset($params['map']) ? (array) $params['map'] : null));
    } else {
        $types = isset($params['types']) ? (array) $params['types'] : array();
        $refusal = ws_api_wtable_import_types_refusal($names, $types);

        if ($refusal !== '') {
            api_fail_validation($refusal, 'types');
        }

        $choice = array('name' => $name, 'plan' => ws_wtable_import_plan($names, $kept['rows'], $types));
    }

    $checked = ws_wtable_import_check($viewer, $table, $kept, $choice);

    if (!$checked['ok']) {
        ws_api_wtable_refused(isset($checked['column']) ? array_merge($checked, array('field' => 'types')) : $checked, lang('Table'));
    }

    $detail = array(
        'table_id'      => $table ? (int) $table['id'] : null,
        'columns'       => $checked['columns'],
        'unmatched'     => $left_out,
        'rows'          => $checked['rows'],
        'updated'       => $checked['updated'],
        'refused_count' => $checked['refused_count'],
        'refused'       => ws_api_wtable_import_refused($checked['refused']),
        'more'          => !empty($read['more']),
        'encoding'      => ws_api_file_set_read($read['set'] ?? null),
    );

    api_dry_run_stop($table ? 'updated' : 'created', 'workspace_table', $detail);

    pg_time_limit(300);

    $result = ws_api_as_owner(function () use ($viewer, $table, $kept, $choice) {
        if ($table !== null) {
            return array('ok' => true, 'table_id' => (int) $table['id'], 'report' => ws_wtable_import_rows($viewer, $table, $kept['rows'], $choice['map']));
        }

        return ws_wtable_import_create($viewer, $choice['name'], $choice['plan'], $kept['rows']);
    });

    if (!$result['ok']) {
        ws_api_wtable_refused($result + array('field' => '', 'status' => 422), lang('Table'));
    }

    $made = ws_api_wtable_or_404($viewer, (int) $result['table_id']);

    api_ok(array(
        'table'         => ws_api_wtable_present($made, ws_wtable_columns((int) $made['id'])),
        'added'         => (int) $result['report']['added'],
        'updated'       => (int) ($result['report']['updated'] ?? 0),
        'refused_count' => (int) $result['report']['refused_count'],
        'refused'       => ws_api_wtable_import_refused($result['report']['refused']),
        'more'          => !empty($read['more']),
        'encoding'      => ws_api_file_set_read($read['set'] ?? null),
    ), $table ? 200 : 201);
}

/**
 * Refused rows as the API gives them: errors an object even when empty.
 *
 * @param array $refused list of line, error, errors
 * @return array
 */
function ws_api_wtable_import_refused($refused)
{
    $out = array();

    foreach ((array) $refused as $line) {
        $out[] = array('line' => (int) $line['line'], 'error' => (string) $line['error'], 'errors' => (object) $line['errors']);
    }

    return $out;
}

function ws_api_wtables_update($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $data = ws_api_wtable_input($params, array('name', 'description'));
    $checked = ws_wtable_update_check($viewer, $table, $data);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table'));
    }

    api_dry_run_stop('updated', 'workspace_table', array('id' => (int) $table['id'], 'fields' => array_keys($checked['sets'])));

    $result = ws_wtable_update($viewer, $table, $data);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table'));
    }

    $table = ws_api_wtable_or_404($viewer, $table['id']);

    api_ok(ws_api_wtable_present($table, ws_wtable_columns((int) $table['id'])));
}

// Where a table belongs decides who reaches it: the person's own decision,
// from their team devices session, as sharing is.
function ws_api_wtables_home($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can move a table into a channel or out of it; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not move a table; the person does.'));
    }

    ws_api_wtable_workspace_check('workspace.tables.home', $params);

    $table = ws_api_wtable_or_404($viewer, $params['id']);
    $channel_id = (int) ($params['channel_id'] ?? 0);
    $checked = ws_wtable_home_set_check($viewer, $table, $channel_id);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table'));
    }

    api_dry_run_stop('updated', 'workspace_table', array('id' => (int) $table['id'], 'channel_id' => (int) $checked['channel_id'], 'changed' => !$checked['same']));

    $result = ws_api_as_owner(function () use ($viewer, $table, $channel_id) {
        return ws_wtable_home_set($viewer, $table, $channel_id);
    });

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table'));
    }

    $table = ws_api_wtable_or_404($viewer, $table['id']);

    api_ok(ws_api_wtable_present($table, ws_wtable_columns((int) $table['id'])));
}

function ws_api_wtables_delete($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_or_404($viewer, $params['id']);
    $checked = ws_wtable_delete_check($viewer, $table);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table'));
    }

    $before = ws_api_wtable_present($table, ws_wtable_columns((int) $table['id']));

    api_dry_run_stop('deleted', 'workspace_table', array('id' => (int) $table['id'], 'rows' => (int) $table['row_count']));

    $result = ws_wtable_delete($viewer, $table);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table'));
    }

    api_ok($before);
}

function ws_api_wtables_deleted($params)
{
    $viewer = ws_api_viewer();

    ws_api_wtables_ready();

    $rows = array_map('ws_api_wtable_deleted_present', ws_wtables_binned($viewer));

    api_ok_list($rows, count($rows));
}

/**
 * Refuses a query that does not fit the table with 422, naming the sort
 * only when the conditions alone fit; returns when it fits.
 *
 * @param array $columns
 * @param array $query ws_wtable_query()
 * @return void
 */
function ws_api_wtable_query_refused($columns, $query)
{
    $refusal = ws_wtable_query_refusal($columns, $query);

    if ($refusal !== '') {
        api_fail(422, 'validation_failed', $refusal, (ws_wtable_query_refusal($columns, array('sort' => 0) + $query) === '') ? 'sort' : 'where');
    }
}

/**
 * A table as a download, Excel or CSV, written as the table screen's
 * Download writes it (ws_wtable_export_write()), with the rows listing's
 * query; the file goes once it is sent.
 */
function ws_api_wtables_export($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_or_404($viewer, $params['id']);
    $format = in_array((string) ($params['format'] ?? 'xlsx'), ws_wtable_export_formats(), true) ? (string) $params['format'] : 'xlsx';
    $columns = ws_wtable_columns((int) $table['id']);
    $query = ws_wtable_query((string) ($params['where'] ?? ''), (string) ($params['join'] ?? 'all'), (int) ($params['sort'] ?? 0), (string) ($params['dir'] ?? 'asc'));

    if (ws_wtable_query_active($query)) {
        ws_api_wtable_query_refused($columns, $query);
    }

    $path = ws_wtable_export_write($viewer, $table, $format, $query);

    if ($path === false) {
        api_fail_server(lang('The file could not be written. Check that data/temp is writable.'));
    }

    // api_send_file() ends the request; the file goes after it is sent.
    register_shutdown_function(function () use ($path) {
        @unlink($path);
    });

    api_send_file($path, ($format === 'csv') ? 'text/csv; charset=utf-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ws_wtable_export_file_name((string) $table['name'], (int) $table['id'], $format));
}

function ws_api_wtables_restore($params)
{
    $viewer = ws_api_viewer();

    ws_api_wtables_ready();

    $table = ws_wtable_binned((int) $params['id']);
    $checked = ws_wtable_restore_check($viewer, $table);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Deleted table'));
    }

    api_dry_run_stop('restored', 'workspace_table', array('id' => (int) $table['id'], 'rows' => (int) $table['row_count']));

    $result = ws_wtable_restore($viewer, $table);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Deleted table'));
    }

    $table = ws_api_wtable_or_404($viewer, $table['id']);

    api_ok(ws_api_wtable_present($table, ws_wtable_columns((int) $table['id'])));
}

/* ---------------------------------------------------------------------------
   Columns
   --------------------------------------------------------------------------- */

/**
 * A column of the table, or a 404.
 *
 * @param array $table
 * @param int   $column_id
 * @return array
 */
function ws_api_wtable_column_or_404($table, $column_id)
{
    $column = ws_wtable_column((int) $table['id'], (int) $column_id);

    if (!$column) {
        api_fail_not_found(lang('Table column'));
    }

    return $column;
}

function ws_api_wtable_columns_create($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $data = ws_api_wtable_input($params, array('name', 'type', 'options'));
    $checked = ws_wtable_column_create_check($viewer, $table, $data);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table'));
    }

    api_dry_run_stop('created', 'workspace_table_column', array('table_id' => (int) $table['id'], 'name' => $checked['sets']['name'], 'type' => $checked['sets']['type'], 'options' => (object) $checked['sets']['options']));

    $result = ws_wtable_column_create($viewer, $table, $data);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table'));
    }

    api_ok(ws_api_wtable_column_present(ws_api_wtable_column_or_404($table, $result['column_id'])), 201);
}

function ws_api_wtable_columns_update($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $column = ws_api_wtable_column_or_404($table, $params['column_id']);
    $data = ws_api_wtable_input($params, array('name', 'options'));
    $given = $data + ws_api_wtable_input($params, array('run_values', 'choice_targets'));
    $move = array_key_exists('position', $params) ? array('position' => $params['position']) : null;

    if (!$data && ($move !== null)) {
        // The place alone is a change of its own: the check below refuses an
        // update with neither a name nor options.
        $checked = array('ok' => true, 'sets' => array(), 'formulas' => array());
    } else {
        $checked = ws_wtable_column_update_check($viewer, $table, $column, $data);
    }

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table column'));
    }

    if ($move !== null) {
        $moved = ws_wtable_column_move_check($viewer, $table, $column, $move);

        if (!$moved['ok']) {
            ws_api_wtable_refused($moved, lang('Table column'));
        }
    }

    $fields = array_keys($checked['sets']);

    if ($move !== null) {
        $fields[] = 'position';
    }

    $detail = array('id' => (int) $column['id'], 'fields' => $fields, 'formulas' => array_map('intval', array_keys($checked['formulas'])));

    // Options that convert the cells meet the type change's refusals.
    if (api_dry_run_requested() && isset($checked['sets']['options']) && ws_wtable_options_convert_cells($column, $checked['sets']['options'])) {
        $retype = ws_wtable_column_retype_check($viewer, $table, $column, array('type' => (string) $column['type'], 'options' => $checked['sets']['options']) + $given);

        if (!$retype['ok']) {
            ws_api_wtable_retype_refused($retype);
        }

        $detail += array('cells' => count($retype['changed'])) + ws_api_wtable_retype_flows($retype);
    }

    api_dry_run_stop('updated', 'workspace_table_column', $detail);

    if ($data || ($move === null)) {
        $result = ws_api_as_owner(function () use ($viewer, $table, $column, $given) {
            return ws_wtable_column_update($viewer, $table, $column, $given);
        });

        if (!$result['ok']) {
            ws_api_wtable_retype_refused($result);
        }
    }

    if ($move !== null) {
        $result = ws_wtable_column_move($viewer, ws_wtable((int) $table['id']), $column, $move);

        if (!$result['ok']) {
            ws_api_wtable_refused($result, lang('Table column'));
        }
    }

    api_ok(ws_api_wtable_column_present(ws_api_wtable_column_or_404($table, $column['id'])));
}

function ws_api_wtable_columns_retype($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $column = ws_api_wtable_column_or_404($table, $params['column_id']);
    $data = ws_api_wtable_input($params, array('type', 'options', 'run_values'));
    $checked = ws_wtable_column_retype_check($viewer, $table, $column, $data);

    if (!$checked['ok']) {
        ws_api_wtable_retype_refused($checked);
    }

    api_dry_run_stop('updated', 'workspace_table_column', array('id' => (int) $column['id'], 'type' => $checked['to']['type'], 'cells' => count($checked['changed'])) + ws_api_wtable_retype_flows($checked));

    $result = ws_api_as_owner(function () use ($viewer, $table, $column, $data) {
        return ws_wtable_column_retype($viewer, $table, $column, $data);
    });

    if (!$result['ok']) {
        ws_api_wtable_retype_refused($result);
    }

    api_ok(ws_api_wtable_column_present(ws_api_wtable_column_or_404($table, $column['id'])));
}

/**
 * The flows a type change converts, the values of theirs it cannot, and
 * the pages whose Data widget's Filter it converts, as the dry run lists
 * them. Pure.
 *
 * @param array $checked ws_wtable_column_retype_check()
 * @return array flows (id, name), run_values (id, name, box, value), and how many flows the owner does not reach are in each (flows_closed, run_values_closed); pages (id, name) and pages_closed
 */
function ws_api_wtable_retype_flows($checked)
{
    $out = array('flows' => array(), 'run_values' => array());
    $text = function ($text) {
        return ((string) $text !== '') ? (string) $text : null;
    };

    foreach ($checked['flows'] as $entry) {
        if ((int) $entry['flow_id'] > 0) {
            $out['flows'][] = array('id' => (int) $entry['flow_id'], 'name' => (string) $entry['flow']);
        }
    }

    foreach ($checked['flow_run'] as $entry) {
        if ((int) $entry['flow_id'] > 0) {
            $out['run_values'][] = array('id' => (int) $entry['flow_id'], 'name' => (string) $entry['flow'], 'box' => $text($entry['box']), 'value' => $text($entry['value']));
        }
    }

    $pages = array();

    foreach ($checked['pages'] as $entry) {
        if ((int) $entry['page_id'] > 0) {
            $pages[(int) $entry['page_id']] = array('id' => (int) $entry['page_id'], 'name' => (string) $entry['page']);
        }
    }

    // What names a status choice that goes and that no row holds.
    foreach ((array) ($checked['flow_left'] ?? array()) as $entry) {
        if ((int) $entry['flow_id'] > 0) {
            $out['flows_left'][] = array('id' => (int) $entry['flow_id'], 'name' => (string) $entry['flow'], 'box' => $text($entry['box']), 'value' => $text($entry['value']));
        }
    }

    foreach ((array) ($checked['page_left'] ?? array()) as $entry) {
        if ((int) $entry['page_id'] > 0) {
            $out['pages_left'][] = array('id' => (int) $entry['page_id'], 'name' => (string) $entry['page'], 'value' => $text($entry['value']));
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_widgets.php');

    $out += array('pages' => array_values($pages), 'pages_closed' => ws_wtable_retype_pages_closed($checked['pages']));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');

    return $out + array('flows_closed' => ws_wtable_retype_flows_closed($checked['flows']), 'run_values_closed' => ws_wtable_retype_flows_closed($checked['flow_run']));
}

/**
 * A refused type change: the cells that do not convert listed in the
 * message (at most 50, by row number, a binned row marked), then the
 * entries of flows and the pages that stop it, else the table's usual
 * refusal.
 *
 * @param array $result ws_wtable_column_retype_check()
 */
function ws_api_wtable_retype_refused($result)
{
    $said = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');

    $entries = function ($entries) {
        return implode('; ', ws_wtable_retype_flow_lines($entries, 50));
    };

    if (((string) $result['error'] === 'cells_not_converted') && !empty($result['faults'])) {
        $parts = array();

        foreach (array_slice($result['faults'], 0, 50) as $fault) {
            $parts[] = 'row ' . (int) $fault['label'] . (!empty($fault['bin']) ? ' (bin)' : '') . ' ' . (string) $fault['error'];
        }

        $more = count($result['faults']) - count($parts);

        $said[] = lang(array('string' => 'These cells do not convert: {var:1}.', 'vars' => implode(', ', $parts) . (($more > 0) ? ' +' . $more : '')));
    }

    if (!empty($result['flow_faults'])) {
        $said[] = lang(array('string' => 'What these flows typed for the column does not convert: {var:1}.', 'vars' => $entries($result['flow_faults'])));
    }

    if (!empty($result['page_faults'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_widgets.php');

        $said[] = lang(array('string' => 'The Filter of the Data widget on these pages does not convert: {var:1}.', 'vars' => implode('; ', ws_wtable_retype_page_lines($result['page_faults'], true, 50))));
    }

    if (!empty($said)) {
        api_fail_validation(implode(' ', $said), 'type');
    }

    if ((string) $result['error'] === 'run_values_left') {
        api_fail_validation(lang(array('string' => 'These flows use the column with a value known only as they run, which cannot be converted: {var:1}. Send run_values true to go on.', 'vars' => $entries($result['flow_run']))), 'run_values');
    }

    ws_api_wtable_refused($result, lang('Table column'));
}

function ws_api_wtable_columns_delete($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $column = ws_api_wtable_column_or_404($table, $params['column_id']);
    $checked = ws_wtable_column_delete_check($viewer, $table, $column);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table column'));
    }

    api_dry_run_stop('deleted', 'workspace_table_column', array('id' => (int) $column['id'], 'table_id' => (int) $table['id']));

    $result = ws_wtable_column_delete($viewer, $table, $column);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table column'));
    }

    api_ok(ws_api_wtable_column_present($column));
}

/* ---------------------------------------------------------------------------
   Rows
   --------------------------------------------------------------------------- */

/**
 * A row of the table as stored, or a 404.
 *
 * @param array $table
 * @param int   $row_id
 * @return array
 */
function ws_api_wtable_row_or_404($table, $row_id)
{
    $row = ws_wtable_row((int) $table['id'], (int) $row_id);

    if (!$row) {
        api_fail_not_found(lang('Table row'));
    }

    return $row;
}

/**
 * A row as it is now, as the API answers it.
 *
 * @param array $table
 * @param int   $row_id
 * @return array
 */
function ws_api_wtable_row_answer($table, $row_id)
{
    $columns = ws_wtable_columns((int) $table['id']);

    return ws_api_wtable_rows_present(ws_api_viewer(), $columns, array(ws_wtable_row_out(ws_api_wtable_row_or_404($table, $row_id), $columns)))[0];
}

function ws_api_wtable_rows_list($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_or_404($viewer, $params['id']);
    $after = 0;
    $after_id = 0;

    if (isset($params['cursor']) && ($params['cursor'] !== '')) {
        $cursor = api_cursor_decode($params['cursor']);

        if ($cursor === null) {
            api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');
        }

        $after = (int) $cursor['v'];
        $after_id = (int) ($cursor['i'] ?? 0);
    }

    $limit = (int) ($params['limit'] ?? 100);
    $columns = ws_wtable_columns((int) $table['id']);

    if (isset($params['key']) && ((string) $params['key'] !== '')) {
        if (ws_wtable_key_column($columns) === null) {
            api_fail_validation(lang('The table has no key column.'), 'key');
        }

        $found = ws_wtable_row_keyed((int) $table['id'], (string) $params['key']);
        $rows = $found ? ws_api_wtable_rows_present($viewer, $columns, array(ws_wtable_row_out($found, $columns))) : array();

        api_ok_list($rows, $limit, null, count($rows));

        return;
    }
    $query = ws_wtable_query((string) ($params['where'] ?? ''), (string) ($params['join'] ?? 'all'), (int) ($params['sort'] ?? 0), (string) ($params['dir'] ?? 'asc'));

    if (ws_wtable_query_active($query)) {
        ws_api_wtable_rows_query($table, $columns, $query, $limit, $after, $after_id, isset($cursor));

        return;
    }

    $page = ws_wtable_rows_page((int) $table['id'], $columns, $after, $limit, $after_id);
    $last = end($page['rows']);

    api_ok_list(ws_api_wtable_rows_present($viewer, $columns, $page['rows']), $limit,
        ($page['next'] !== null) ? api_cursor_encode($page['next'], (int) $last['id']) : null, (int) $table['row_count']);
}

/**
 * The rows a query keeps, a page of them: refused with 422 when it does not
 * fit the table; worked out over every row (a table holds at most 5000), so
 * the cursor is an offset into the rows kept, its id 0. A cursor of the
 * plain listing (an id past 0) answers 400.
 *
 * @param array $table
 * @param array $columns
 * @param array $query     ws_wtable_query()
 * @param int   $limit
 * @param int   $from      the cursor's offset
 * @param int   $cursor_id the cursor's id
 * @param bool  $paging    a cursor was given
 * @return void
 */
function ws_api_wtable_rows_query($table, $columns, $query, $limit, $from, $cursor_id, $paging)
{
    if ($paging && ($cursor_id !== 0)) {
        api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');
    }

    ws_api_wtable_query_refused($columns, $query);

    $kept = ws_wtable_query_rows($columns, ws_wtable_rows((int) $table['id'], $columns), $query);
    $page = ws_wtable_query_page($kept, $from, $limit);

    api_ok_list(ws_api_wtable_rows_present(ws_api_viewer(), $columns, $page['rows']), $limit,
        ($page['next'] !== null) ? api_cursor_encode($page['next'], 0) : null, count($kept));
}

function ws_api_wtable_rows_get($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_or_404($viewer, $params['id']);

    api_ok(ws_api_wtable_row_answer($table, $params['row_id']));
}

function ws_api_wtable_rows_create($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $data = array('cells' => array_key_exists('cells', $params) ? $params['cells'] : array());
    $checked = ws_wtable_row_create_check($viewer, $table, $data);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table'));
    }

    api_dry_run_stop('created', 'workspace_table_row', array('table_id' => (int) $table['id'], 'cells' => (object) $checked['cells']));

    $result = ws_wtable_row_create($viewer, $table, $data);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table'));
    }

    api_ok(ws_api_wtable_row_answer($table, $result['row_id']), 201);
}

function ws_api_wtable_rows_update($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $row = ws_api_wtable_row_or_404($table, $params['row_id']);
    $data = ws_api_wtable_input($params, array('cells', 'revision'));
    $checked = ws_wtable_row_update_check($viewer, $table, $row, $data);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table row'));
    }

    api_dry_run_stop('updated', 'workspace_table_row', array('id' => (int) $row['id'], 'cells' => (object) $checked['cells']));

    $result = ws_wtable_row_update($viewer, $table, $row, $data);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table row'));
    }

    api_ok(ws_api_wtable_row_answer($table, $row['id']));
}

function ws_api_wtable_rows_move($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $row = ws_api_wtable_row_or_404($table, $params['row_id']);
    $data = ws_api_wtable_input($params, array('position'));
    $checked = ws_wtable_row_move_check($viewer, $table, $row, $data);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table row'));
    }

    api_dry_run_stop('moved', 'workspace_table_row', array('id' => (int) $row['id'], 'position' => $checked['position']));

    $result = ws_wtable_row_move($viewer, $table, $row, $data);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table row'));
    }

    api_ok(ws_api_wtable_row_answer($table, $row['id']));
}

function ws_api_wtable_rows_delete($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $row = ws_api_wtable_row_or_404($table, $params['row_id']);
    $data = ws_api_wtable_input($params, array('revision'));
    $checked = ws_wtable_row_delete_check($viewer, $table, $row, $data);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table row'));
    }

    $before = ws_api_wtable_row_present(ws_wtable_row_out($row, ws_wtable_columns((int) $table['id'])));

    api_dry_run_stop('deleted', 'workspace_table_row', array('id' => (int) $row['id'], 'table_id' => (int) $table['id'],
        'links_cleared' => (int) (ws_wtable_link_counts((int) $table['id'], array((int) $row['id']))[(int) $row['id']] ?? 0)));

    $result = ws_wtable_row_delete($viewer, $table, $row, $data);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table row'));
    }

    api_ok($before);
}

function ws_api_wtable_rows_deleted($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/api/list_order.php');
    $rows = ws_wtable_bin_rows($viewer, $table, 201, api_list_after_sql($params, true, 'id', 'deleted_at'));
    $next = api_list_page_next($rows, 200, true, 'bin_id', 'deleted_at');

    api_ok_list(array_map('ws_api_wtable_bin_row_present', $rows), count($rows), $next);
}

function ws_api_wtable_rows_restore($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $bin = ws_wtable_bin_row((int) $table['id'], (int) $params['bin_id']);
    $checked = ws_wtable_row_restore_check($viewer, $table, $bin);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Deleted row'));
    }

    api_dry_run_stop('restored', 'workspace_table_row', array('bin_id' => (int) $bin['id'], 'id' => (int) $bin['row_id'], 'table_id' => (int) $table['id']));

    $result = ws_wtable_row_restore($viewer, $table, $bin);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Deleted row'));
    }

    api_ok(ws_api_wtable_row_answer(ws_api_wtable_or_404($viewer, $table['id']), $result['row_id']));
}

function ws_api_wtable_rows_purge($params)
{
    ws_api_person_only(lang('Only the person, signed in on a device, can delete a row for good; an application cannot do it for them.'));

    $viewer = ws_api_viewer();
    $table = ws_api_wtable_writable($viewer, $params['id']);
    $bin = ws_wtable_bin_row((int) $table['id'], (int) $params['bin_id']);
    $checked = ws_wtable_bin_row_delete_check($viewer, $table, $bin);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Deleted row'));
    }

    // The row as the bin lists it (its expiry included), for the answer:
    // read from the entry itself, so one older than the list's newest
    // entries is found too.
    $columns = ws_wtable_columns((int) $table['id']);
    $was = ws_wtable_bin_row_view($bin, $columns, ws_wtable_formulas_bound($columns), ws_wtable_bin_days());

    api_dry_run_stop('deleted', 'workspace_table_row', array('bin_id' => (int) $bin['id'], 'id' => (int) $bin['row_id'], 'table_id' => (int) $table['id']));

    $result = ws_wtable_bin_row_delete($viewer, $table, $bin);

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Deleted row'));
    }

    api_ok(ws_api_wtable_bin_row_present($was));
}

function ws_api_wtable_flow($params)
{
    $viewer = ws_api_viewer();

    ws_api_wtable_workspace_check('workspace.tables.flow', $params);
    $table = ws_api_wtable_or_404($viewer, $params['id']);
    $chosen = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_flow.php');

    foreach (array_keys(ws_wtable_flow_roles()) as $role) {
        $chosen[$role] = (int) ($params[$role] ?? 0);
    }

    // Every check of the window, the save's included, before the dry run.
    $checked = ws_wtable_flow_create($viewer, $table, $chosen, true);

    if (!$checked['ok']) {
        ws_api_wtable_flow_refused($checked);
    }

    $answer = function ($result, $flow) {
        return array(
            'flow'  => $flow,
            'tasks' => (int) ($result['compiled']['tasks'] ?? 0),
            'notes' => ws_wtable_flow_notes($result['compiled']),
        );
    };

    api_dry_run_stop('created', 'workspace_flow', $answer($checked, null));

    $result = ws_api_as_owner(function () use ($viewer, $table, $chosen) {
        return ws_wtable_flow_create($viewer, $table, $chosen);
    });

    if (!$result['ok']) {
        ws_api_wtable_flow_refused($result);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

    api_ok($answer($result, ws_api_flow_answer($viewer, $result['flow_id'])), 201);
}

/**
 * A refusal of ws_wtable_flow_create() as the API answers it.
 *
 * @param array $result ok, error, status
 */
function ws_api_wtable_flow_refused($result)
{
    $status = (int) ($result['status'] ?? 422);

    if ($status === 404) {
        api_fail_not_found(lang('Table'));
    }

    if (in_array($status, array(403, 503), true)) {
        api_fail($status, ($status === 403) ? 'forbidden' : 'service_unavailable', (string) $result['error']);
    }

    api_fail_validation((string) $result['error'], 'step');
}

/* ---------------------------------------------------------------------------
   Shares
   --------------------------------------------------------------------------- */

/**
 * The shares of a table as the application may see them
 * (ws_wtable_shares_list()): to the application Claude works through, a
 * share in a channel where Claude may not be asked is left out.
 *
 * @param array $viewer
 * @param array $table
 * @return array[]
 */
function ws_api_wtable_shares_seen($viewer, $table)
{
    $rows = (array) ws_wtable_shares_list($viewer, $table);

    if (!ws_api_is_claude()) {
        return $rows;
    }

    return array_values(array_filter($rows, function ($share) {
        if ((string) $share['target_type'] !== 'channel') {
            return true;
        }

        $channel = ws_channel((int) $share['target_id']);

        return $channel && ws_claude_channel_allowed($channel);
    }));
}

/**
 * One share of a table as it is now, or a 404.
 *
 * @param array $viewer
 * @param array $table
 * @param int   $share_id
 * @return array
 */
function ws_api_wtable_share_answer($viewer, $table, $share_id)
{
    $found = null;

    foreach (ws_api_wtable_shares_seen($viewer, $table) as $share) {
        if ((int) $share['id'] === (int) $share_id) {
            $found = $share;
            break;
        }
    }

    if ($found === null) {
        api_fail_not_found(lang('Table share'));
    }

    return ws_api_wtable_share_present($found);
}

function ws_api_wtable_shares_list($params)
{
    $viewer = ws_api_viewer();
    $table = ws_api_wtable_or_404($viewer, $params['id']);
    $rows = array_map('ws_api_wtable_share_present', ws_api_wtable_shares_seen($viewer, $table));

    api_ok_list($rows, count($rows));
}

// Sharing widens who reads a table: the person's own decision, from their
// team devices session, never an application key or an OAuth connection. No
// MCP tool, and the application an assistant works through is refused too.
function ws_api_wtable_shares_set($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can share a table or take a share back; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not share a table; the person does.'));
    }

    ws_api_wtable_workspace_check('workspace.table_shares.set', $params);

    $table = ws_api_wtable_or_404($viewer, $params['id']);
    $data = array(
        'target_type' => (string) ($params['target_type'] ?? ''),
        'target_id'   => (int) ($params['target_id'] ?? 0),
        'level'       => (string) ($params['level'] ?? 'view'),
    );

    // The checks ws_wtable_share_set() makes, made first so that a dry run
    // meets the same refusals.
    $checked = ws_wtable_share_set_check($viewer, $table, $data);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table'));
    }

    api_dry_run_stop(is_array($checked['existing']) ? 'updated' : 'created', 'workspace_table_share', array(
        'table_id'    => (int) $table['id'],
        'target_type' => $checked['target_type'],
        'target_id'   => $checked['target_id'],
        'level'       => $checked['level'],
        'existing'    => is_array($checked['existing']) ? (int) $checked['existing']['id'] : null,
    ));

    $result = ws_api_as_owner(function () use ($viewer, $table, $data) {
        return ws_wtable_share_set($viewer, $table, $data);
    });

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table'));
    }

    api_ok(ws_api_wtable_share_answer($viewer, $table, $result['share_id']), $result['created'] ? 201 : 200);
}

/**
 * A table whose site access the owner manages, or the API's refusal: 503
 * before the step that adds it ran, 404 for a table they do not reach, 403
 * for one they do not manage.
 *
 * @param array $viewer
 * @param int   $id
 * @return array ws_wtable() row with access
 */
function ws_api_wtable_site_access_table($viewer, $id)
{
    $table = ws_api_wtable_or_404($viewer, $id);

    if (!pg_data_site_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    if (!ws_wtable_may($table['access'], 'manage')) {
        api_fail(403, 'forbidden', lang('Only whoever manages the table may see or change its site access.'));
    }

    return $table;
}

function ws_api_wtable_site_access_get($params)
{
    $table = ws_api_wtable_site_access_table(ws_api_viewer(), $params['id']);

    api_ok(ws_api_wtable_site_access_present($table));
}

// Opening a table to the site widens who reads it further than a share:
// the person's own decision, from their team devices session, as sharing
// is. The checks and the save are the Site access tab's own.
function ws_api_wtable_site_access_set($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can open a table to the site; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not open a table to the site; the person does.'));
    }

    $table = ws_api_wtable_site_access_table($viewer, $params['id']);
    $input = array('revision' => (int) $params['revision']) + pg_data_site_api_input($params, pg_data_site_rules_read($table['site_rules'] ?? null));
    $checked = ws_wtable_site_save_check($viewer, $table, $input);

    if (!$checked['ok']) {
        ws_api_wtable_site_access_refused($checked, $table);
    }

    $levels = array();

    foreach ($input['levels'] as $action => $level) {
        $levels[$action] = pg_data_site_level_keys()[$level];
    }

    api_dry_run_stop('updated', 'workspace_table_site_access', array('table_id' => (int) $table['id']) + $levels);

    $result = ws_api_as_owner(function () use ($viewer, $table, $input) {
        return ws_wtable_site_save($viewer, $table, $input);
    });

    if (!$result['ok']) {
        ws_api_wtable_site_access_refused($result, $table);
    }

    $table = ws_api_wtable_site_access_table($viewer, $params['id']);

    api_ok(ws_api_wtable_site_access_present($table));
}

/**
 * A refused site access save, as the API answers it: the revision and the
 * rules in their own words, the rest as any table refusal.
 *
 * @param array $result ws_wtable_site_save_check()
 * @param array $table
 */
function ws_api_wtable_site_access_refused($result, $table)
{
    if ($result['error'] === 'revision_missing') {
        api_fail(409, 'revision_missing', lang('The table was changed meanwhile. Read its site access again and send its revision.') . ' '
            . lang(array('string' => 'Revision now: {var:1}.', 'vars' => (string) (int) $table['revision'])), 'revision');
    }

    if ($result['error'] === 'site_invalid') {
        api_fail_validation((string) ($result['message'] ?? pg_data_site_problem_text(array($result['field']))), pg_data_site_api_problem_field($result['field']));
    }

    ws_api_wtable_refused($result, lang('Table'));
}

// Taking a share back is the owner's own decision as sharing is.
function ws_api_wtable_shares_delete($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can share a table or take a share back; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();

    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not share a table; the person does.'));
    }

    $table = ws_api_wtable_or_404($viewer, $params['id']);
    $checked = ws_wtable_share_remove_check($viewer, $table, (int) $params['share_id']);

    if (!$checked['ok']) {
        ws_api_wtable_refused($checked, lang('Table'));
    }

    $before = ws_api_wtable_share_answer($viewer, $table, (int) $checked['share']['id']);

    api_dry_run_stop('deleted', 'workspace_table_share', array(
        'id'          => (int) $checked['share']['id'],
        'table_id'    => (int) $table['id'],
        'target_type' => (string) $checked['share']['target_type'],
        'target_id'   => (int) $checked['share']['target_id'],
    ));

    $result = ws_api_as_owner(function () use ($viewer, $table, $checked) {
        return ws_wtable_share_remove($viewer, $table, (int) $checked['share']['id']);
    });

    if (!$result['ok']) {
        ws_api_wtable_refused($result, lang('Table'));
    }

    api_ok($before);
}
