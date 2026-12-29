<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a widget's loop area the site leaves out (Cart Link, the sign-in
 * region, the error page and the other one-screen kinds): the renderer drops
 * the loop's slot, so nothing new may land there, on any way of adding. A
 * paste, a duplicate, a click in the palette, a drop on the Overview and a
 * move with the keys or the "Move…" window all put the element right after
 * the area, in the widget; what already stands in the area is moved about in
 * it and out of it. The list of kinds is read against the renderers. The
 * functions are cut out of assets/js/style_designer.src.js and run under
 * Node; skipped where there is no Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function designer_loop_left_out_js()
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
}

// A part of `$js` from `$from` to the end of the first `$to` after it.
function designer_loop_left_out_cut($js, $from, $to)
{
	$a = strpos($js, $from);
	$b = ($a === false) ? false : strpos($js, $to, $a);

	pg_assert_true($b !== false, 'the designer has ' . trim($from));

	return ($b === false) ? '' : substr($js, $a, $b + strlen($to) - $a);
}

// Runs `$cases` (JavaScript expressions), each on fresh trees, and returns
// their values; null without Node. The page holds paragraph P and widget 7
// (WREF); the widget's root W holds link A, loop area LOOP and paragraph Z.
// `kind(type, inside)` sets the widget's kind and what LOOP holds. X is a
// paragraph and LIST a list "Products in the cart", in no tree yet.
function designer_loop_left_out_run(array $cases)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$js = designer_loop_left_out_js();
	$src = '';

	foreach (array('_SD_TEXT_SINK_TAGS', '_SD_REQUIRED_SECTIONS', '_SW_ACCOUNT_SINGLE', '_SW_ONE_SCREEN') as $var) {
		$src .= designer_loop_left_out_cut($js, "\n    var " . $var . ' = ', ";\n");
	}

	foreach (array('findParent', '_findParentInShared', '_findParentAnywhere', '_sdAnyParent', '_nodeInTree', '_resolveSharedSid', '_isInsideSystemWidget',
		'isDescendant', 'isDescendantOf', 'isLockedEffective', 'hasLockedAncestor', 'lockedAncestorOf', '_sdSharedOwnerOf', 'collectSharedIds',
		'_sdDragSharedIds', '_sdSharedChildIds', '_sdSharedReaches', '_subtreeContainsLoopArea', '_sdRequiredSectionIn',
		'_sdListIsSourced', '_sdDragIsList', '_sdListsAbove', '_sdFirstLoopArea', '_sdPaletteCfg', '_sdLoopLeftOut', '_sdLeftOutAreaOf', '_sdLeftOutBlocks', '_sdBesideLeftOut',
		'_sdIsTextSink', '_sdCopyData', '_sdPasteSpot', '_sdPasteRepeats', '_sdPasteShape', '_sdPasteFits', '_sdPasteNodes',
		'onDuplicate', '_sdDuplicateNodes', '_sdInsertSpot', '_sdTreeDropWhy', '_sdTreeDropCode', '_sdTreeDropTarget', '_sdMoveCheck', '_sdMoveNodes',
		'_sdTreeKeyPlan', '_sdTreeKeyMove') as $fn) {
		$src .= designer_loop_left_out_cut($js, "\n    function " . $fn . '(', "\n    }\n");
	}

	// canDrop() with the helpers it is written next to.
	$from = strpos($js, '// ── Semantic HTML validation helpers');
	$to = strpos($js, '// insertCtx: null (append)', (int) $from);
	pg_assert_true(($from !== false) && ($to !== false), 'the designer has canDrop() and its helpers');
	$src .= substr($js, $from, $to - $from);

	$stubs = <<<'JS'
var tree, selectedNode = null, selectedNodes = [], _sharedCache = {}, _sharedDirty = {}, _lockedIndex = null, dragData = null;
function _sdTurnBox() { return null; } function _sdNodeMarkup() { return ''; } function createFromPalette(t, e) { return N('PAL', t, e); }
var nodeIdCounter = 0, _sdPaletteShapes = {}, _sdPaletteDry = false;
var _collab = { mayEdit: true }, toasts = [], nextId = 0;
function gid() { return 'new_' + (++nextId); }
function cloneTree(n) { return JSON.parse(JSON.stringify(n)); }
function _sdT(s, v) { return v === undefined ? s : s.replace('{var}', v); }
function esc(s) { return String(s); }
function sdToast(m) { toasts.push(m); }
function saveState() {} function render() {} function renderProperties() {} function expandAncestors() {} function scrollCanvasToNode() {}
function _sdTreeMoveSelect() {} function _sdReadOnlyNudge() {} function _parentIndexFor() { return null; }
function _sdMayEdit() { return true; } function _sdCanEditNode() { return true; } function _blockDuplicateWithToast() { return false; }
function _sdComponentOnly() { return false; } function _cfAdoptAdded() {} function _cfMail() { return { bindAll: function () {} }; }
function _sdCopyFreshIds() {} function _sdIdsInUse() { return {}; } function _sdCoCopyFields() {} function _sdVarsEnsure() {}
function _sdPlacementOnPage() { return null; } function _sdListPlaceOk() { return true; } function _sdWidgetPrintsForm() { return false; }
function _sdTreeDropName(n) { return n._id; } function _sdTreeRowName(n) { return n._id; }
var li = { style: { getPropertyValue: function () { return '0'; } } };
function N(id, type, props, kids) { return { _id: id, type: type, props: props || {}, children: kids || [] }; }
function txt(id) { return N(id, 'content', { contentType: 'paragraph', text: id }); }
var P, WREF, W, A, LOOP, Z, X, LIST, IN1, IN2;
function fresh() {
    P = txt('P'); A = N('A', 'semantic', { tag: 'a' }); LOOP = N('LOOP', 'loop_area'); Z = txt('Z'); X = txt('X');
    IN1 = txt('IN1'); IN2 = N('IN2', 'semantic', { tag: 'div' });
    LIST = N('LIST', 'loop_area', { source: 'cart.items' }, [txt('NAME')]);
    WREF = N('WREF', 'shared_ref', { sharedId: 7 });
    W = N('W', 'root', {}, [A, LOOP, Z]); tree = N('T', 'root', {}, [P, WREF]);
    _sharedDirty = {}; toasts = []; selectedNode = null; selectedNodes = [];
}
function kind(type, inside, more) {
    LOOP.children = inside || [];
    _sharedCache = { 7: { tree: W, system_region_config: JSON.stringify(Object.assign({ regionType: type }, more || {})) } };
}
function one(k) { return k._id.indexOf('new_') === 0 ? '+' + (k.props.text || k.props.source || k.props.tag) : k._id; }
function ids(n) { return n.children.map(one).join(','); }
function both() { return ids(W) + ' | ' + ids(LOOP); }
function payload(n) { return { source: 'node', type: n.type, node: n }; }
function spot(s) { return s.parent._id + (s.sibling ? '>' + s.sibling._id : ''); }
function drop(t) { return (t.ok ? t.parent._id + (t.sib ? '>' + t.sib._id : '') + '@' + t.place : t.code); }
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgloopout');
	file_put_contents($file, $stubs . "\n" . $src . "\nvar answers = [];\n"
		. implode('', array_map(function ($case) {
			return "fresh(); answers.push((function () { " . $case . " })());\n";
		}, $cases))
		. 'console.log(JSON.stringify(answers));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Every way of adding puts the new element right after the area.
function test_designer_loop_left_out_every_way_lands_beside()
{
	$r = designer_loop_left_out_run(array(
		'kind("cart_link"); return canDrop(payload(LIST), LOOP);',
		'kind("cart_link"); selectedNode = LOOP; _sdPasteNodes([LIST]); return both() + " " + JSON.stringify(_sharedDirty);',
		'kind("cart_link", [IN1]); selectedNode = IN1; _sdPasteNodes([X, LIST]); return both();',
		'kind("cart_link", [IN2]); selectedNode = IN2; _sdPasteNodes([X]); return both();',
		'kind("cart_link", [IN1]); onDuplicate(IN1); return both();',
		'kind("cart_link", [IN1, IN2]); _sdDuplicateNodes([IN1, IN2]); return both();',
		'kind("cart_link"); selectedNode = LOOP; return spot(_sdInsertSpot(payload(LIST)));',
		'kind("cart_link", [IN2]); selectedNode = IN2; return spot(_sdInsertSpot({ source: "palette", type: "semantic", extra: { tag: "div" } }));',
		'kind("cart_link"); return drop(_sdTreeDropTarget({ source: "palette", type: "semantic", extra: { tag: "div" } }, LOOP, null, false, li, []));',
		'kind("cart_link", [IN1]); return drop(_sdTreeDropTarget(payload(P), LOOP, IN1, false, li, [P]));',
		'kind("cart_link"); _sdMoveNodes([P], LOOP, "inside"); return both() + " | " + ids(tree);',
		'kind("cart_link", [IN1]); _sdMoveNodes([A], IN1, "before"); return both();',
	));

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		false,
		'A,LOOP,+cart.items,Z |  {"7":true}',
		'A,LOOP,+X,+cart.items,Z | IN1',
		'A,LOOP,+X,Z | IN2',
		'A,LOOP,+IN1,Z | IN1',
		'A,LOOP,+IN1,+div,Z | IN1,IN2',
		'W>LOOP',
		'W>LOOP',
		'W>LOOP@3',
		'W>LOOP@3',
		'A,LOOP,P,Z |  | WREF',
		'LOOP,A,Z | IN1',
	), $r, 'canDrop() refuses; the paste with the area, a paragraph and a box in it selected, both duplicates, the palette click, the Overview drop and the moves land right after the area');
}

// A parent that does not take the element, a locked one too, is stepped over; an element that
// already stands beside the area stays and the reason is said.
function test_designer_loop_left_out_place_follows_the_drop_rules()
{
	$r = designer_loop_left_out_run(array(
		'kind("cart_link"); var ROW = N("ROW", "row", {}, [LOOP]); W.children = [A, ROW, Z]; selectedNode = LOOP; _sdPasteNodes([X]); return ids(W) + " | " + ids(ROW);',
		'kind("cart_link"); return drop(_sdTreeDropTarget(payload(Z), LOOP, null, false, li, [Z]));',
		'kind("cart_link"); _sdMoveNodes([Z], LOOP, "inside"); return both() + " " + toasts.length;',
		'kind("cart_link"); var BOX = N("BOX", "semantic", { tag: "div", _locked: true }, [LOOP]); W.children = [A, BOX, Z]; return drop(_sdTreeDropTarget(payload(P), LOOP, null, false, li, [P]));',
		'kind("cart_link"); return _sdTreeDropCode(payload(P), LOOP) + ": " + _sdTreeDropWhy("off", "LOOP");',
	));

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'A,ROW,+X,Z | LOOP',
		'same',
		'A,LOOP,Z |  1',
		'W>BOX@3',
		'off: Nothing new goes into LOOP: it is left out of the output',
	), $r, 'after the row that takes no paragraph; the element right after the area stays; after a locked box around the area');
}

// What a saved design holds there stays, may be moved about in the area and
// may be moved out of it.
function test_designer_loop_left_out_kept_parts_can_leave()
{
	$r = designer_loop_left_out_run(array(
		'kind("cart_link", [IN1, IN2]); _sdMoveNodes([IN2], IN1, "before"); return both();',
		'kind("cart_link", [IN1, IN2]); _sdTreeKeyMove(IN1, "out"); return both();',
		'kind("cart_link", [LIST]); _sdMoveNodes([LIST], A, "before"); return both();',
		'kind("cart_link", [IN1, IN2]); return drop(_sdTreeDropTarget(payload(IN1), LOOP, IN2, true, li, [IN1]));',
		'kind("cart_link", [IN2]); return drop(_sdTreeDropTarget(payload(IN2), IN2, null, false, li, [IN2]));',
	));

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'A,LOOP,Z | IN2,IN1',
		'A,LOOP,IN1,Z | IN2',
		'LIST,A,LOOP,Z | ',
		'LOOP>IN2@2',
		'self',
	), $r, 'reordered in the area, taken out with the keys and with a move, never dropped into itself');
}

// A kind whose loop is printed takes the element as before: a listing, a
// single record printed once, My Account with its list on; a list inside a
// widget that leaves its main loop out is no such area.
function test_designer_loop_left_out_other_kinds_unchanged()
{
	$into = 'selectedNode = LOOP; _sdPasteNodes([X]); return both();';
	$r = designer_loop_left_out_run(array(
		'kind("form_list_view"); ' . $into,
		'kind("form_item_view"); ' . $into,
		'kind("login_form"); ' . $into,
		'kind("my_account", [], { show_submissions: true }); ' . $into,
		'kind("my_account"); ' . $into,
		'kind("cart_link"); W.children.push(LIST); selectedNode = LIST; _sdPasteNodes([X]); return ids(W) + " | " + ids(LIST);',
	));

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'A,LOOP,Z | +X', 'A,LOOP,Z | +X', 'A,LOOP,Z | +X', 'A,LOOP,Z | +X',
		'A,LOOP,+X,Z | ',
		'A,LOOP,Z,LIST | NAME,+X',
	), $r, 'only My Account without its list leaves the area out here');
}

// The kinds the designer names are the ones whose renderer drops the slot
// with everything in it.
function test_designer_loop_left_out_kinds_match_the_renderers()
{
	$js = designer_loop_left_out_js();
	$named = array();

	foreach (array('_SW_ACCOUNT_SINGLE', '_SW_ONE_SCREEN') as $var) {
		preg_match_all('/(\w+): 1/', designer_loop_left_out_cut($js, "\n    var " . $var . ' = ', ";\n"), $m);
		$named = array_merge($named, $m[1]);
	}

	sort($named);
	$dropping = array();

	foreach ($named as $kind) {
		foreach (glob(PG_FUNCTIONS_DIR . '/includes/fn/widgets*.php') as $file) {
			$php = str_replace("\r\n", "\n", (string) pg_test_read_source($file));
			$a = strpos($php, "\nfunction _render_system_widget_" . $kind . '(');

			if ($a === false) {
				continue;
			}

			$body = substr($php, $a, (int) strpos($php, "\n}\n", $a) - $a);

			if (strpos($body, "str_replace('<!--pg-loop-slot-->', '',") !== false) {
				$dropping[] = $kind;
			}
		}
	}

	pg_assert_same($named, $dropping, 'the renderer of every named kind drops the loop\'s slot');
}

// The canvas hides the area with what it holds, and the Overview and the
// Options panel say so.
function test_designer_loop_left_out_is_hidden_and_said()
{
	$js = designer_loop_left_out_js();

	pg_assert_true(strpos($js, 'if (node.children && node.children.length && !_sdLoopLeftOut(_sysWidgetRenderCfg)) {') !== false, 'a filled area the site leaves out is not drawn');
	pg_assert_true(strpos($js, 'var hideRows = hideLoop && _sdLoopLeftOut(_sysWidgetRenderCfg);') !== false, 'nor are its rows inside a table');
	pg_assert_true(strpos($js, 'lockBadge + offBadge + sharedBadge') !== false, 'its Overview row carries the mark');
	pg_assert_true(strpos($js, '_sdWidgetSwitchRow(node) + _sdLeftOutHint(node)') !== false, 'an element in it says so over its options');
}
