/**
 * Pinegrap - Enterprise Website Platform
 *
 * Simple spreadsheet formulas in the browser: the twin of
 * includes/fn/office_formula.php (read a formula into a tree, the cells it
 * reads, its text, its value) and of pg_office_xlsx_formula_results() in
 * includes/fn/office_edit.php (a sheet's formulas worked out in dependency
 * order, a circle #REF!). The workbook grid (pg_office_view.js) draws with it
 * at once what the save works out on the server; the server's result is the
 * one written. Both run the same test cases (tests/office_formula_twin_test.php).
 *
 *   var F = window.pgOfficeFormula;
 *   var tree = F.parse('=SUM(A1:A3)*2', 'tr');   // null: not a simple formula
 *   F.text(tree);                                // "SUM(A1:A3)*2"
 *   F.value(tree, { 1: { 0: 1 }, 2: { 0: 2 } }); // 6
 *
 * Cells are { row: { column: value } }, row 1-based, column 0-based; a value
 * is a number, a text, true/false, null or '' for empty, or { error: code }.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // Excel's limits, as PG_OFFICE_FORMULA_MAX_LENGTH, _MAX_DEPTH and
    // _MAX_ARGUMENTS. The length is counted in UTF-8 bytes, as strlen().
    var MAX_LENGTH = 8192;
    var MAX_DEPTH = 64;
    var MAX_ARGUMENTS = 255;

    // The functions worked out here. Their names in a language come from
    // the editor's words (pg_office_formula_view_functions(), define()), so
    // the registry of includes/fn/office_formula.php is the only list.
    var ENGLISH = {
        SUM: 'SUM', AVERAGE: 'AVERAGE', MIN: 'MIN', MAX: 'MAX', COUNT: 'COUNT', PRODUCT: 'PRODUCT', MEDIAN: 'MEDIAN',
        IF: 'IF', IFERROR: 'IFERROR', AND: 'AND', OR: 'OR', NOT: 'NOT',
        ROUND: 'ROUND', ROUNDUP: 'ROUNDUP', ROUNDDOWN: 'ROUNDDOWN', ABS: 'ABS', SQRT: 'SQRT', POWER: 'POWER', MOD: 'MOD'
    };
    var LOCAL = {};
    var COMPARE = { '=': true, '<>': true, '<': true, '>': true, '<=': true, '>=': true };

    // As pg_office_formula_arity(): [fewest, most, ranges] arguments.
    function arity(name) {
        switch (name) {
            case 'IF':
                return [3, 3, false];
            case 'IFERROR':
            case 'ROUND':
            case 'ROUNDUP':
            case 'ROUNDDOWN':
            case 'POWER':
            case 'MOD':
                return [2, 2, false];
            case 'NOT':
            case 'ABS':
            case 'SQRT':
                return [1, 1, false];
        }

        return [1, MAX_ARGUMENTS, true];
    }

    function own(object, key) {
        return Object.prototype.hasOwnProperty.call(object, key);
    }

    function bytes(text) {
        var count = 0;

        for (var index = 0; index < text.length; index++) {
            var code = text.charCodeAt(index);

            if (code < 0x80) {
                count += 1;
            } else if (code < 0x800) {
                count += 2;
            } else if (code >= 0xD800 && code <= 0xDBFF) {
                count += 4;
                index++;
            } else {
                count += 3;
            }
        }

        return count;
    }

    // English name => local name in a language; English when it has none.
    function names(language) {
        language = String(language || '').toLowerCase();

        return own(LOCAL, language) ? LOCAL[language] : ENGLISH;
    }

    // The local names of a language from the editor's rows ({ name, local }):
    // English name => local name, for the functions worked out here.
    function define(rows, language) {
        var local = {};

        language = String(language || '').toLowerCase();

        (rows || []).forEach(function (row) {
            if (row && own(ENGLISH, row.name) && typeof row.local === 'string' && row.local !== '') {
                local[row.name] = row.local;
            }
        });

        Object.keys(ENGLISH).forEach(function (english) {
            if (!own(local, english)) {
                local[english] = english;
            }
        });

        LOCAL[language] = local;
    }

    // Upper case, the Turkish dotted and dotless i read as I and the other
    // Turkish letters without their marks ("EGER" is "EĞER").
    var MARKS = { 'ı': 'I', 'İ': 'I', 'ğ': 'G', 'Ğ': 'G', 'ş': 'S', 'Ş': 'S', 'ç': 'C', 'Ç': 'C', 'ö': 'O', 'Ö': 'O', 'ü': 'U', 'Ü': 'U' };

    function nameKey(name) {
        return String(name).replace(/[ıİğĞşŞçÇöÖüÜ]/g, function (letter) {
            return MARKS[letter];
        }).replace(/[a-z]/g, function (letter) {
            return letter.toUpperCase();
        });
    }

    function functionName(name, language) {
        var key = nameKey(name);
        var english;

        for (english in ENGLISH) {
            if (own(ENGLISH, english) && key === english) {
                return english;
            }
        }

        var local = names(language);

        for (english in local) {
            if (own(local, english) && key === nameKey(local[english])) {
                return english;
            }
        }

        return null;
    }

    // As pg_office_formula_typed(): a typed formula read the site's way. Where
    // the decimal is a comma, a comma between two digits of a figure is its
    // decimal comma ("B2*1,5" is "B2*1.5"); any other comma, ";" and a comma
    // followed by a space part arguments; a digit inside a word starts no
    // figure.
    function typed(value, decimalComma) {
        value = String(value === null || value === undefined ? '' : value);

        if (!decimalComma || value.indexOf(',') < 0) {
            return value;
        }

        var out = '';
        var at = 0;
        var before = /[A-Za-z0-9_.$\u0080-\uFFFF]/;
        var figure = /^([0-9]+),(?=[0-9])/;

        while (at < value.length) {
            var character = value.charAt(at);
            var match = (character >= '0' && character <= '9' && !(at > 0 && before.test(value.charAt(at - 1))))
                ? figure.exec(value.slice(at)) : null;

            if (match) {
                out += match[1] + '.';
                at += match[0].length;

                var digits = /^[0-9]*/.exec(value.slice(at))[0];

                out += digits;
                at += digits.length;
                continue;
            }

            out += character;
            at++;
        }

        return out;
    }

    // [kind, text] tokens, or null for a character no simple formula holds.
    function tokens(text) {
        var list = [];
        var at = 0;
        var kinds = {
            '+': 'op', '-': 'op', '*': 'op', '/': 'op', '^': 'op', '=': 'compare', '<': 'compare', '>': 'compare',
            '%': 'percent', '(': 'open', ')': 'close', ':': 'colon', ',': 'separator', ';': 'separator'
        };
        var number = /^(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?/;
        var word = /^[A-Za-z_$\u0080-￿][A-Za-z0-9_.$\u0080-￿]*/;

        while (at < text.length) {
            var character = text.charAt(at);

            if (character === ' ' || character === '\t' || character === '\n' || character === '\r') {
                at++;
                continue;
            }

            var rest = text.slice(at);
            var match = number.exec(rest);

            if (match) {
                list.push(['number', match[0]]);
                at += match[0].length;
                continue;
            }

            match = word.exec(rest);

            if (match) {
                list.push(['word', match[0]]);
                at += match[0].length;
                continue;
            }

            var pair = text.substr(at, 2);

            if (pair === '<>' || pair === '<=' || pair === '>=') {
                list.push(['compare', pair]);
                at += 2;
                continue;
            }

            if (!own(kinds, character)) {
                return null;
            }

            list.push([kinds[character], character]);
            at++;
        }

        return list;
    }

    function cellNode(word) {
        var match = /^(\$?)([A-Za-z]{1,3})(\$?)([1-9][0-9]{0,6})$/.exec(word);

        if (!match) {
            return null;
        }

        var letters = match[2].toUpperCase();
        var column = 0;

        for (var index = 0; index < letters.length; index++) {
            column = (column * 26) + (letters.charCodeAt(index) - 64);
        }

        var row = parseInt(match[4], 10);

        if (column > 16384 || row > 1048576) {
            return null;
        }

        return { type: 'cell', row: row, column: column - 1, absolute_column: match[1] === '$', absolute_row: match[3] === '$' };
    }

    function peek(state) {
        return (state.position < state.tokens.length) ? state.tokens[state.position] : [null, null];
    }

    // Comparisons, the lowest of all operators, left to right.
    function parseCompare(state) {
        var left = parseSum(state);

        while (left !== null) {
            var token = peek(state);

            if (token[0] !== 'compare') {
                break;
            }

            state.position++;

            var right = parseSum(state);

            if (right === null) {
                return null;
            }

            left = { type: 'binary', op: token[1], left: left, right: right };
        }

        return left;
    }

    function parseSum(state) {
        var left = parseProduct(state);

        while (left !== null) {
            var token = peek(state);

            if (token[0] !== 'op' || (token[1] !== '+' && token[1] !== '-')) {
                break;
            }

            state.position++;

            var right = parseProduct(state);

            if (right === null) {
                return null;
            }

            left = { type: 'binary', op: token[1], left: left, right: right };
        }

        return left;
    }

    function parseProduct(state) {
        var left = parsePower(state);

        while (left !== null) {
            var token = peek(state);

            if (token[0] !== 'op' || (token[1] !== '*' && token[1] !== '/')) {
                break;
            }

            state.position++;

            var right = parsePower(state);

            if (right === null) {
                return null;
            }

            left = { type: 'binary', op: token[1], left: left, right: right };
        }

        return left;
    }

    // Powers, left to right as in Excel (2^3^2 is 64).
    function parsePower(state) {
        var left = parseUnary(state);

        while (left !== null) {
            var token = peek(state);

            if (token[0] !== 'op' || token[1] !== '^') {
                break;
            }

            state.position++;

            var right = parseUnary(state);

            if (right === null) {
                return null;
            }

            left = { type: 'binary', op: token[1], left: left, right: right };
        }

        return left;
    }

    // A leading minus or plus binds closer than ^, * and /, as in Excel
    // (-2^2 is 4); a percent sign after a value divides it by 100.
    function parseUnary(state) {
        var token = peek(state);

        if (token[0] === 'op' && (token[1] === '-' || token[1] === '+')) {
            state.position++;

            if (++state.depth > MAX_DEPTH) {
                return null;
            }

            var operand = parseUnary(state);

            state.depth--;

            return (operand === null) ? null : { type: 'unary', op: token[1], operand: operand };
        }

        var node = parsePrimary(state);
        var levels = 0;

        while (node !== null && peek(state)[0] === 'percent') {
            if (state.depth + (++levels) > MAX_DEPTH) {
                return null;
            }

            state.position++;
            node = { type: 'percent', operand: node };
        }

        return node;
    }

    function parsePrimary(state) {
        var token = peek(state);

        if (token[0] === 'number') {
            state.position++;

            var value = parseFloat(token[1]);

            return isFinite(value) ? { type: 'number', value: value } : null;
        }

        if (token[0] === 'open') {
            state.position++;

            if (++state.depth > MAX_DEPTH) {
                return null;
            }

            var inner = parseCompare(state);

            state.depth--;

            if (inner === null || peek(state)[0] !== 'close') {
                return null;
            }

            state.position++;

            return { type: 'group', inner: inner };
        }

        if (token[0] !== 'word') {
            return null;
        }

        state.position++;

        var next = peek(state)[0];

        if (next === 'open') {
            return parseCall(state, token[1]);
        }

        var cell = cellNode(token[1]);

        if (cell === null) {
            return null;
        }

        if (next !== 'colon') {
            return cell;
        }

        state.position++;

        var end = peek(state);
        var to = (end[0] === 'word') ? cellNode(end[1]) : null;

        if (to === null) {
            return null;
        }

        state.position++;

        return { type: 'range', from: cell, to: to };
    }

    function parseCall(state, name) {
        var english = functionName(name, state.language);

        if (english === null || ++state.depth > MAX_DEPTH) {
            return null;
        }

        state.position++;

        var list = [];
        var allowed = arity(english);

        while (true) {
            var argument = parseCompare(state);

            if (argument === null || list.length >= allowed[1]) {
                return null;
            }

            list.push(argument);

            var kind = peek(state)[0];

            state.position++;

            if (kind === 'close') {
                break;
            }

            if (kind !== 'separator') {
                return null;
            }
        }

        if (list.length < allowed[0]) {
            return null;
        }

        state.depth--;

        return { type: 'function', name: english, arguments: list };
    }

    // A range stands only as the argument of a function that takes ranges,
    // alone or in brackets.
    function rangesPlaced(node, argument) {
        switch (node.type) {
            case 'range':
                return argument;
            case 'group':
                return rangesPlaced(node.inner, argument);
            case 'unary':
            case 'percent':
                return rangesPlaced(node.operand, false);
            case 'binary':
                return rangesPlaced(node.left, false) && rangesPlaced(node.right, false);
            case 'function':
                var ranges = arity(node.name)[2];

                for (var index = 0; index < node.arguments.length; index++) {
                    if (!rangesPlaced(node.arguments[index], ranges)) {
                        return false;
                    }
                }
        }

        return true;
    }

    // As pg_office_formula_gives_number(): a comparison, AND, OR or NOT at
    // the top (in brackets, after a leading plus, as an answer of IF or
    // IFERROR there) would give a truth value.
    function givesNumber(node) {
        node = reference(node);

        if (node.type === 'binary') {
            return !own(COMPARE, node.op);
        }

        if (node.type !== 'function') {
            return true;
        }

        switch (node.name) {
            case 'AND':
            case 'OR':
            case 'NOT':
                return false;
            case 'IF':
                return givesNumber(node.arguments[1]) && givesNumber(node.arguments[2]);
            case 'IFERROR':
                return givesNumber(node.arguments[0]) && givesNumber(node.arguments[1]);
        }

        return true;
    }

    // A formula's text as a tree, or null when it is not a simple formula.
    function parse(text, language) {
        text = String(text === null || text === undefined ? '' : text).replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, '');

        if (text.charAt(0) === '=') {
            text = text.slice(1);
        }

        if (text === '' || bytes(text) > MAX_LENGTH) {
            return null;
        }

        var list = tokens(text);

        if (!list || !list.length) {
            return null;
        }

        var state = { tokens: list, position: 0, depth: 0, language: String(language || 'en') };
        var tree = parseCompare(state);

        if (tree === null || state.position !== list.length || !rangesPlaced(tree, false) || !givesNumber(tree)) {
            return null;
        }

        return tree;
    }

    function area(node) {
        return [
            Math.min(node.from.row, node.to.row),
            Math.min(node.from.column, node.to.column),
            Math.max(node.from.row, node.to.row),
            Math.max(node.from.column, node.to.column)
        ];
    }

    // The areas a formula reads, in written order, each once.
    function cells(node) {
        var seen = {};
        var list = [];

        (function collect(part) {
            var found = null;

            switch (part.type) {
                case 'cell':
                    found = [part.row, part.column, part.row, part.column];
                    break;
                case 'range':
                    found = area(part);
                    break;
                case 'group':
                    collect(part.inner);
                    return;
                case 'unary':
                case 'percent':
                    collect(part.operand);
                    return;
                case 'binary':
                    collect(part.left);
                    collect(part.right);
                    return;
                case 'function':
                    part.arguments.forEach(collect);
                    return;
                default:
                    return;
            }

            var key = found.join(',');

            if (!own(seen, key)) {
                seen[key] = true;
                list.push(found);
            }
        })(node);

        return list;
    }

    function reads(node, row, column) {
        return cells(node).some(function (part) {
            return row >= part[0] && row <= part[2] && column >= part[1] && column <= part[3];
        });
    }

    function columnName(column) {
        var name = '';

        column += 1;

        while (column > 0) {
            var rest = (column - 1) % 26;

            name = String.fromCharCode(65 + rest) + name;
            column = Math.floor((column - 1) / 26);
        }

        return name;
    }

    function trimZeros(text) {
        return (text.indexOf('.') !== -1) ? text.replace(/0+$/, '').replace(/\.$/, '') : text;
    }

    // As pg_office_formula_number_text(): whole numbers below 1E+15 plain,
    // others with 15 significant digits as sprintf('%.15G') gives them, an
    // exponent of two digits at least.
    function numberText(value) {
        value = Number(value);

        if (value === Math.floor(value) && Math.abs(value) < 1e15) {
            return (value === 0) ? '0' : value.toFixed(0);
        }

        var exponential = value.toExponential(14);
        var exponent = parseInt(exponential.slice(exponential.indexOf('e') + 1), 10);

        if (exponent < -4 || exponent >= 15) {
            var mantissa = trimZeros(exponential.slice(0, exponential.indexOf('e')));
            var digits = String(Math.abs(exponent));

            return mantissa + 'E' + (exponent < 0 ? '-' : '+') + (digits.length < 2 ? '0' + digits : digits);
        }

        return trimZeros(value.toFixed(14 - exponent));
    }

    // A tree as text without "=": Excel's stored form, or with the
    // language's function names for showing; with decimalComma a figure
    // takes the decimal comma and arguments are parted by "; ".
    function text(node, language, decimalComma) {
        switch (node.type) {
            case 'number':
                return decimalComma ? numberText(node.value).replace('.', ',') : numberText(node.value);
            case 'cell':
                return (node.absolute_column ? '$' : '') + columnName(node.column) + (node.absolute_row ? '$' : '') + node.row;
            case 'range':
                return text(node.from, language, decimalComma) + ':' + text(node.to, language, decimalComma);
            case 'group':
                return '(' + text(node.inner, language, decimalComma) + ')';
            case 'unary':
                return node.op + text(node.operand, language, decimalComma);
            case 'percent':
                return text(node.operand, language, decimalComma) + '%';
            case 'binary':
                return text(node.left, language, decimalComma) + node.op + text(node.right, language, decimalComma);
            case 'function':
                return names(language)[node.name] + '(' + node.arguments.map(function (child) {
                    return text(child, language, decimalComma);
                }).join(decimalComma ? '; ' : ',') + ')';
        }

        return '';
    }

    function error(code) {
        return { error: String(code) };
    }

    function isError(value) {
        return value !== null && typeof value === 'object' && own(value, 'error');
    }

    function ungroup(node) {
        while (node.type === 'group') {
            node = node.inner;
        }

        return node;
    }

    // Without brackets and leading pluses: Excel's leading plus does
    // nothing, so =+A1 is still one reference.
    function reference(node) {
        node = ungroup(node);

        while (node.type === 'unary' && node.op === '+') {
            node = ungroup(node.operand);
        }

        return node;
    }

    function cellValue(sheet, row, column) {
        if (!sheet || !own(sheet, row) || !sheet[row] || typeof sheet[row] !== 'object' || !own(sheet[row], column)) {
            return null;
        }

        var value = sheet[row][column];

        return (value === '' || value === undefined) ? null : value;
    }

    function finite(value) {
        if (!isFinite(value)) {
            return error('#NUM!');
        }

        // A negative zero is written as 0.
        return (value === 0) ? 0 : value;
    }

    // A value as a number for arithmetic, as Excel converts it.
    function number(value) {
        if (isError(value)) {
            return value;
        }

        if (value === null || value === undefined) {
            return 0;
        }

        if (typeof value === 'boolean') {
            return value ? 1 : 0;
        }

        if (typeof value === 'number') {
            return value;
        }

        // Only ASCII white space, as PHP's pattern: JavaScript's \s would also
        // pass over a no-break space, which Excel does not.
        var match = /^[ \t\n\v\f\r]*([+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?)[ \t\n\v\f\r]*(%?)[ \t\n\v\f\r]*$/.exec(String(value));

        if (match) {
            var found = parseFloat(match[1]);

            return finite(match[2] === '%' ? found / 100 : found);
        }

        return error('#VALUE!');
    }

    // As pg_office_formula_area_keys(): the whole-number keys of an object
    // from the first to the last, in order; counted through when the span
    // is no longer than the object's keys, else picked out and sorted. An
    // object's size costs a walk over its keys, so a short span (a row's
    // two cells) is counted through without asking it.
    function areaKeys(object, first, last) {
        var list = [];

        if (last - first >= 4096) {
            var keys = Object.keys(object);

            if (keys.length <= last - first) {
                return keys.map(Number).filter(function (key) {
                    return key === Math.floor(key) && key >= first && key <= last;
                }).sort(function (a, b) { return a - b; });
            }
        }

        for (var key = first; key <= last; key++) {
            if (own(object, key)) {
                list.push(key);
            }
        }

        return list;
    }

    // The values given inside an area, row by row, left to right, empty
    // ones left out; only the rows and columns inside it when they are the
    // smaller part (a running total reads each row's range at its own
    // cost, not the whole sheet's).
    function areaValues(sheet, part) {
        var list = [];

        areaKeys(sheet || {}, part[0], part[2]).forEach(function (row) {
            if (!sheet[row] || typeof sheet[row] !== 'object') {
                return;
            }

            areaKeys(sheet[row], part[1], part[3]).forEach(function (column) {
                var value = sheet[row][column];

                if (value !== null && value !== '' && value !== undefined) {
                    list.push(value);
                }
            });
        });

        return list;
    }

    // As pg_office_formula_power(): 0^0 #NUM!, 0 to a negative power
    // #DIV/0!, no real root or a result too large #NUM!.
    function power(base, exponent) {
        if (base === 0) {
            if (exponent === 0) {
                return error('#NUM!');
            }

            if (exponent < 0) {
                return error('#DIV/0!');
            }
        }

        return finite(Math.pow(base, exponent));
    }

    // A value's place in Excel's order: number (or empty) 0, text 1,
    // logical value 2.
    function rank(value) {
        if (typeof value === 'boolean') {
            return 2;
        }

        return (typeof value === 'string') ? 1 : 0;
    }

    // Texts without regard to the case of A to Z, in the order of their
    // code points, as PHP's strcmp() orders UTF-8 bytes.
    function compareTexts(left, right) {
        var lower = function (letter) { return letter.toLowerCase(); };
        var a = left.replace(/[A-Z]/g, lower);
        var b = right.replace(/[A-Z]/g, lower);
        var length = Math.min(a.length, b.length);

        for (var index = 0; index < length; index++) {
            var x = a.charCodeAt(index);
            var y = b.charCodeAt(index);

            if (x !== y) {
                // A surrogate half (U+D800 to U+DFFF) stands for a code
                // point above U+FFFF: it sorts after U+E000 to U+FFFF.
                x += (x >= 0xD800 && x <= 0xDFFF) ? 0x2000 : ((x >= 0xE000) ? -0x800 : 0);
                y += (y >= 0xD800 && y <= 0xDFFF) ? 0x2000 : ((y >= 0xE000) ? -0x800 : 0);

                return (x < y) ? -1 : 1;
            }
        }

        return (a.length === b.length) ? 0 : ((a.length < b.length) ? -1 : 1);
    }

    // As pg_office_formula_compare(): -1, 0 or 1 in Excel's order; numbers
    // to 15 significant digits.
    function compare(left, right) {
        if (left === null && right === null) {
            return 0;
        }

        var blanks = [0, '', false];
        var leftRank = rank(left);
        var rightRank = rank(right);

        if (left === null) {
            left = blanks[rightRank];
            leftRank = rightRank;
        } else if (right === null) {
            right = blanks[leftRank];
            rightRank = leftRank;
        }

        if (leftRank !== rightRank) {
            return (leftRank < rightRank) ? -1 : 1;
        }

        if (leftRank === 0) {
            left = parseFloat(Number(left).toPrecision(15));
            right = parseFloat(Number(right).toPrecision(15));
        } else if (leftRank === 1) {
            left = compareTexts(left, right);
            right = 0;
        } else {
            left = left ? 1 : 0;
            right = right ? 1 : 0;
        }

        return (left < right) ? -1 : ((left > right) ? 1 : 0);
    }

    // A value as a condition: a number true unless 0, empty false, a text
    // #VALUE!.
    function condition(value) {
        if (isError(value)) {
            return value;
        }

        if (value === null || value === undefined || typeof value === 'boolean') {
            return !!value;
        }

        if (typeof value === 'number') {
            return value !== 0;
        }

        return error('#VALUE!');
    }

    // As pg_office_formula_target(): { area } for a reference (one IF
    // chooses too), else { value }.
    function target(node, sheet) {
        node = ungroup(node);

        if (node.type === 'cell') {
            return { area: [node.row, node.column, node.row, node.column] };
        }

        if (node.type === 'range') {
            return { area: area(node) };
        }

        if (node.type === 'function' && node.name === 'IF') {
            var holds = condition(result(node.arguments[0], sheet));

            return isError(holds) ? { value: holds } : target(node.arguments[holds ? 1 : 2], sheet);
        }

        return { value: result(node, sheet) };
    }

    // As pg_office_formula_logical(): AND or OR.
    function logical(node, sheet) {
        var found = [];

        for (var index = 0; index < node.arguments.length; index++) {
            var part = target(node.arguments[index], sheet);
            var values = part.area ? areaValues(sheet, part.area) : [part.value];

            for (var spot = 0; spot < values.length; spot++) {
                var one = values[spot];

                if (isError(one)) {
                    return one;
                }

                if (typeof one === 'boolean') {
                    found.push(one);
                } else if (typeof one === 'number') {
                    found.push(one !== 0);
                } else if (typeof one === 'string' && !part.area) {
                    return error('#VALUE!');
                }
            }
        }

        if (!found.length) {
            return error('#VALUE!');
        }

        return (node.name === 'AND') ? found.indexOf(false) === -1 : found.indexOf(true) !== -1;
    }

    function call(node, sheet) {
        var list = node.arguments;
        var found;

        switch (node.name) {
            case 'IF':
                found = condition(result(list[0], sheet));

                return isError(found) ? found : result(list[found ? 1 : 2], sheet);
            case 'IFERROR':
                found = result(list[0], sheet);

                if (isError(found)) {
                    found = result(list[1], sheet);
                }

                // A value, not a reference: an empty cell is 0.
                return (found === null || found === undefined) ? 0 : found;
            case 'NOT':
                found = condition(result(list[0], sheet));

                return isError(found) ? found : !found;
            case 'AND':
            case 'OR':
                return logical(node, sheet);
            case 'ROUND':
            case 'ROUNDUP':
            case 'ROUNDDOWN':
            case 'ABS':
            case 'SQRT':
            case 'POWER':
            case 'MOD':
                return arithmetic(node, sheet);
        }

        var counting = node.name === 'COUNT';
        var numbers = [];

        for (var index = 0; index < list.length; index++) {
            var part = target(list[index], sheet);
            var value;

            if (part.area) {
                var values = areaValues(sheet, part.area);

                for (var spot = 0; spot < values.length; spot++) {
                    value = values[spot];

                    if (isError(value)) {
                        if (!counting) {
                            return value;
                        }
                    } else if (typeof value === 'number') {
                        numbers.push(value);
                    }
                }

                continue;
            }

            value = number(part.value);

            if (isError(value)) {
                if (!counting) {
                    return value;
                }

                continue;
            }

            numbers.push(value);
        }

        var total = 0;

        numbers.forEach(function (one) { total += one; });

        switch (node.name) {
            case 'COUNT':
                return numbers.length;
            case 'SUM':
                return finite(total);
            case 'AVERAGE':
                return numbers.length ? finite(total / numbers.length) : error('#DIV/0!');
            case 'MIN':
            case 'MAX':
                // A loop, not Math.min.apply(): a large range holds more
                // numbers than one call takes as arguments.
                return numbers.reduce(function (best, one) {
                    return (node.name === 'MIN') ? Math.min(best, one) : Math.max(best, one);
                }, numbers.length ? numbers[0] : 0);
            case 'PRODUCT':
                return finite(numbers.reduce(function (product, one) {
                    return product * one;
                }, numbers.length ? 1 : 0));
            case 'MEDIAN':
                if (!numbers.length) {
                    return error('#NUM!');
                }

                numbers.sort(function (a, b) { return a - b; });

                var middle = Math.floor(numbers.length / 2);

                return finite((numbers.length % 2) ? numbers[middle] : (numbers[middle - 1] + numbers[middle]) / 2);
        }

        return error('#VALUE!');
    }

    // A text of decimal digits plus one in its last place ("99" "100").
    function digitsUp(digits) {
        var place = digits.length - 1;

        while (place >= 0 && digits.charAt(place) === '9') {
            place--;
        }

        if (place < 0) {
            return '1' + digits.replace(/9/g, '0');
        }

        return digits.slice(0, place) + String(Number(digits.charAt(place)) + 1) + digits.slice(place + 1).replace(/9/g, '0');
    }

    // As pg_office_formula_shown_digits(): a positive number's 15 digits as
    // Excel shows them and the power of ten of the first, read off the
    // 25-digit text half away from zero on the 16th digit.
    function shownDigits(value) {
        var text = value.toExponential(24);
        var at = text.indexOf('e');
        var all = text.slice(0, at).replace('.', '');
        var digits = all.slice(0, 15);
        var exponent = parseInt(text.slice(at + 1), 10);

        if (Number(all.charAt(15)) >= 5) {
            digits = digitsUp(digits);

            if (digits.length > 15) {
                digits = digits.slice(0, 15);
                exponent++;
            }
        }

        return [digits, exponent];
    }

    // As pg_office_formula_round(): ROUND, ROUNDUP or ROUNDDOWN on the
    // decimal text of the 15 digits Excel shows, never Math.round().
    function round(value, digits, name) {
        digits = Math.max(-400, Math.min(400, digits));
        digits = (digits < 0) ? Math.ceil(digits) : Math.floor(digits);

        if (value === 0) {
            return 0;
        }

        var shown = shownDigits(Math.abs(value));
        var kept = shown[1] + digits + 1;
        var text;

        if (kept >= 15) {
            text = shown[0] + 'E' + (shown[1] - 14);
        } else {
            var head = (kept > 0) ? shown[0].slice(0, kept) : '0';
            var rest = (kept > 0) ? shown[0].slice(kept) : new Array(1 - kept).join('0') + shown[0];
            var up = (name === 'ROUND') ? Number(rest.charAt(0)) >= 5 : (name === 'ROUNDUP' && /[1-9]/.test(rest));

            text = (up ? digitsUp(head) : head) + 'E' + (-digits);
        }

        var rounded = parseFloat(text);

        return finite(value < 0 ? -rounded : rounded);
    }

    // As pg_office_formula_arithmetic(): ROUND, ROUNDUP, ROUNDDOWN, ABS,
    // SQRT, POWER or MOD over one number an argument.
    function arithmetic(node, sheet) {
        var numbers = [];

        for (var index = 0; index < node.arguments.length; index++) {
            var one = evaluate(node.arguments[index], sheet);

            if (isError(one)) {
                return one;
            }

            numbers.push(one);
        }

        switch (node.name) {
            case 'ABS':
                return finite(Math.abs(numbers[0]));
            case 'SQRT':
                return (numbers[0] < 0) ? error('#NUM!') : finite(Math.sqrt(numbers[0]));
            case 'POWER':
                return power(numbers[0], numbers[1]);
            case 'MOD':
                if (numbers[1] === 0) {
                    return error('#DIV/0!');
                }

                // % is exact and takes the sign of the number, as fmod().
                var rest = numbers[0] % numbers[1];

                if (rest !== 0 && (rest < 0) !== (numbers[1] < 0)) {
                    rest += numbers[1];
                }

                return finite(rest);
        }

        return round(numbers[0], numbers[1], node.name);
    }

    // A node's value as a number or an error.
    function evaluate(node, sheet) {
        return number(result(node, sheet));
    }

    // One of + - * / ^ over two numbers.
    function arithmetic2(op, left, right) {
        switch (op) {
            case '+':
                return finite(left + right);
            case '-':
                return finite(left - right);
            case '*':
                return finite(left * right);
            case '/':
                return (right === 0) ? error('#DIV/0!') : finite(left / right);
        }

        return power(left, right);
    }

    // As pg_office_formula_binary(): + - * / ^ over numbers, a comparison
    // over the values as they are; the first error met is the value. A
    // left-leaning chain of + - * / ^ (=1+1+…+1, up to 4096 terms) is
    // folded in a loop from its first term: one call level a term overflows
    // a fresh page's stack past about 2700 terms.
    function binary(node, sheet) {
        var comparing = own(COMPARE, node.op);

        if (!comparing) {
            var chain = [];
            var at = node;

            while (at.type === 'binary' && !own(COMPARE, at.op)) {
                chain.push(at);
                at = at.left;
            }

            var total = evaluate(at, sheet);

            for (var link = chain.length - 1; link >= 0 && !isError(total); link--) {
                var term = evaluate(chain[link].right, sheet);

                total = isError(term) ? term : arithmetic2(chain[link].op, total, term);
            }

            return total;
        }

        var left = result(node.left, sheet);

        if (isError(left)) {
            return left;
        }

        var right = result(node.right, sheet);

        if (isError(right)) {
            return right;
        }

        var order = compare(left, right);

        switch (node.op) {
            case '=':
                return order === 0;
            case '<>':
                return order !== 0;
            case '<':
                return order < 0;
            case '>':
                return order > 0;
            case '<=':
                return order <= 0;
        }

        return order >= 0;
    }

    // As pg_office_formula_result(): a value as Excel passes it on, null for
    // an empty cell; a leading plus does nothing.
    function result(node, sheet) {
        var operand;

        switch (node.type) {
            case 'number':
                return node.value;
            case 'cell':
                return cellValue(sheet, node.row, node.column);
            case 'group':
                return result(node.inner, sheet);
            case 'unary':
                if (node.op === '+') {
                    return result(node.operand, sheet);
                }

                operand = evaluate(node.operand, sheet);

                return isError(operand) ? operand : finite(-operand);
            case 'percent':
                operand = evaluate(node.operand, sheet);

                return isError(operand) ? operand : finite(operand / 100);
            case 'binary':
                return binary(node, sheet);
            case 'function':
                return call(node, sheet);
        }

        return error('#VALUE!');
    }

    // A formula's value; a cell it gives as it is (=A1, =(A1), =+A1, the
    // answer IF chooses) stays as it is, an empty one is 0.
    function value(tree, sheet) {
        var found = result(tree, sheet);

        if (found === null || found === undefined) {
            return 0;
        }

        return (typeof found === 'number') ? finite(found) : found;
    }

    // A sheet's formulas worked out, dependencies first (Tarjan's strongly
    // connected parts); a circle is #REF!, a formula reading an unknown cell
    // or an unknown result has none (null). `formulas` is ref => [row,
    // column, tree], `values` the other cells, `unknown` { row: { column:
    // true } }. Gives ref => value.
    function results(formulas, values, unknown) {
        var byRow = {};
        var refs = Object.keys(formulas);
        var readsOf = {};
        var blind = {};

        refs.forEach(function (ref) {
            var formula = formulas[ref];

            (byRow[formula[0]] = byRow[formula[0]] || {})[formula[1]] = ref;
        });

        refs.forEach(function (ref) {
            var found = {};
            var order = [];
            var dark = false;

            // Only the formula rows and columns inside each area are
            // visited (areaKeys()), so a sheet of row formulas is not
            // formulas times formula rows.
            cells(formulas[ref][2]).forEach(function (part) {
                areaKeys(byRow, part[0], part[2]).forEach(function (row) {
                    areaKeys(byRow[row], part[1], part[3]).forEach(function (column) {
                        var other = byRow[row][column];

                        if (!own(found, other)) {
                            found[other] = true;
                            order.push(other);
                        }
                    });
                });

                if (!dark) {
                    areaKeys(unknown || {}, part[0], part[2]).forEach(function (row) {
                        if (unknown[row] && typeof unknown[row] === 'object' && areaKeys(unknown[row], part[1], part[3]).length) {
                            dark = true;
                        }
                    });
                }
            });

            readsOf[ref] = order;
            blind[ref] = dark;
        });

        var index = {};
        var low = {};
        var stack = [];
        var onStack = {};
        var next = 0;
        var parts = [];

        function visit(ref) {
            index[ref] = low[ref] = next++;
            stack.push(ref);
            onStack[ref] = true;

            readsOf[ref].forEach(function (other) {
                if (!own(index, other)) {
                    visit(other);
                    low[ref] = Math.min(low[ref], low[other]);
                } else if (own(onStack, other)) {
                    low[ref] = Math.min(low[ref], index[other]);
                }
            });

            if (low[ref] !== index[ref]) {
                return;
            }

            var part = [];
            var member;

            do {
                member = stack.pop();
                delete onStack[member];
                part.push(member);
            } while (member !== ref);

            parts.push(part);
        }

        refs.forEach(function (ref) {
            if (!own(index, ref)) {
                visit(ref);
            }
        });

        var out = {};
        var sheet = {};

        Object.keys(values || {}).forEach(function (row) {
            sheet[row] = {};
            Object.keys(values[row]).forEach(function (column) {
                sheet[row][column] = values[row][column];
            });
        });

        parts.forEach(function (part) {
            var circle = part.length > 1 || readsOf[part[0]].indexOf(part[0]) !== -1;

            part.forEach(function (ref) {
                var found = null;

                if (circle) {
                    found = error('#REF!');
                } else if (!blind[ref] && readsOf[ref].every(function (other) { return out[other] !== null && out[other] !== undefined; })) {
                    found = value(formulas[ref][2], sheet);
                }

                out[ref] = found;

                if (found !== null) {
                    (sheet[formulas[ref][0]] = sheet[formulas[ref][0]] || {})[formulas[ref][1]] = found;
                }
            });
        });

        return out;
    }

    var api = {
        define: define,
        names: names,
        nameKey: nameKey,
        functionName: functionName,
        typed: typed,
        tokens: tokens,
        parse: parse,
        cells: cells,
        reads: reads,
        numberText: numberText,
        text: text,
        error: error,
        isError: isError,
        number: number,
        value: value,
        results: results
    };

    if (typeof window !== 'undefined') {
        window.pgOfficeFormula = api;
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }
})();
