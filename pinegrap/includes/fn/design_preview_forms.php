<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The forms of a template's preview (pg_design_template_preview_html(),
// includes/fn/designer.php): which fields one draws, and what a press on its
// button or on Add to Cart answers, since a preview sends nothing.
//
// Not in the functions.php manifest: loaded with require_once where a
// preview is drawn.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The layout of a custom form as a visitor of the site gets it: without the
 * fields for office use only (_pg_cf_controls() and
 * pg_cf_drop_control_nodes(), as the site's own drawing), and with the rule of
 * a field shown only for some answers written on its control, for the
 * preview's script (_pg_tpl_preview_foot()).
 *
 * @param array $tree the widget's layout
 * @return array
 */
function _pg_tpl_preview_form_tree($tree)
{
    $fields = array();
    foreach (_pg_cf_controls($tree) as $field) {
        $fields[mb_strtolower((string)$field['name'], 'UTF-8')] = $field;
    }
    return _pg_tpl_preview_form_node($tree, $fields);
}

// One element of the form. An element that held nothing but a field left out
// carries _pg_cf_empty, and the element around it leaves it out.
function _pg_tpl_preview_form_node($node, $fields)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return $node;
    $drop = array();
    foreach ($node['children'] as $i => $child) {
        $tag = (isset($child['type'], $child['props']['tag']) && $child['type'] === 'semantic') ? strtolower((string)$child['props']['tag']) : '';
        if (!in_array($tag, array('input', 'select', 'textarea'), true)) continue;
        $attrs = _pg_cf_node_attrs($child);
        $key = mb_strtolower(pg_cf_clean_field_name(isset($attrs['name']) ? $attrs['name'] : ''), 'UTF-8');
        if ($key === '' || !isset($fields[$key])) continue;
        if (!empty($fields[$key]['office_use_only'])) {
            $drop[] = array('node' => $child, 'id' => isset($attrs['id']) ? $attrs['id'] : '', 'html' => '');
        } elseif (isset($fields[$key]['rules']['shown_when'])) {
            _pg_form_node_set_attr($node['children'][$i], 'data-pg-preview-shown', json_encode($fields[$key]['rules']['shown_when'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }
    if ($drop) {
        $node['children'] = pg_cf_drop_control_nodes($node['children'], $drop);
        if (!$node['children'] && isset($node['type']) && $node['type'] === 'semantic') $node['props']['_pg_cf_empty'] = true;
    }
    $children = array();
    foreach ($node['children'] as $child) {
        $child = _pg_tpl_preview_form_node($child, $fields);
        if (empty($child['props']['_pg_cf_empty'])) $children[] = $child;
    }
    $node['children'] = $children;
    return $node;
}

/**
 * What a preview prints before </body> beside the page's own scripts:
 * nothing on it is submitted. A press on Add to Cart opens the template's
 * cart page or says that no order is taken. A press on a form's button, or
 * Enter in one of its fields, opens the page the form asks (a search in the
 * header) or says that the form is not sent. The line is a live region,
 * there from the start, so it is read out when it is filled. In the tour's
 * frame (by its name) another page of the template is asked of the tour
 * (pg_design_tour_html()); elsewhere it opens as any link.
 *
 * A form drawn without a <form> element (a custom form, the sign-in pages)
 * is known by data-pg-preview-form on its widget (_pg_tpl_preview_tree()).
 *
 * @param string $html the page drawn so far
 * @return string
 */
function _pg_tpl_preview_foot($html)
{
    $foot = '<script>document.addEventListener("submit",function(e){e.preventDefault();},true);'
        . 'function pgPreviewOpen(a){if(window.name!=="pg-design-tour"||parent===window)return false;var q;try{q=new URL(a,location.href).searchParams;}catch(x){return false;}'
        . 'if(!q.get("template")||!q.get("page"))return false;parent.postMessage({pgDesignPreviewOpen:q.get("page")},"*");return true;}'
        . 'document.addEventListener("click",function(e){var a=e.target.closest?e.target.closest("a[href]"):null;'
        . 'if(!a||a.getAttribute("href").charAt(0)==="#"||e.button||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;if(pgPreviewOpen(a.href))e.preventDefault();});</script>';
    if (!preg_match('/data-pg-preview-(?:cart|form)|<form\b|type="submit"/', $html)) return $foot;
    $foot .= '<style>'
        . '#pg-preview-note{box-sizing:border-box;position:fixed;left:50%;bottom:1.5rem;transform:translateX(-50%);z-index:2000;width:max-content;max-width:calc(100% - 2rem);'
        . 'padding:.75rem 1.25rem;border:1px solid #6b7280;border-radius:.5rem;background:#1f2937;color:#fff;font-size:1rem;line-height:1.4;text-align:center}'
        . '#pg-preview-note:empty{visibility:hidden}</style>'
        . '<div id="pg-preview-note" role="status" data-text="' . h(lang('This is a preview of the template: it takes no order.')) . '"'
        . ' data-form="' . h(lang('This is a preview of the template: the form is not sent.')) . '"></div>'
        . '<script>(function(){var n=document.getElementById("pg-preview-note"),still=document.getElementById("pg-preview-still"),t=0;'
        // The forms of a picture of the page take no pointer; this one is used.
        . 'if(still)still.remove();'
        . 'function stop(e){e.preventDefault();e.stopPropagation();}'
        . 'function say(k){n.textContent=n.getAttribute(k);clearTimeout(t);t=setTimeout(function(){n.textContent="";},6000);}'
        . 'function open(a){if(!pgPreviewOpen(a))location.href=a;}'
        // The page a form asks for, unless it is the one shown.
        . 'function send(f){var a=f&&f.getAttribute("action")||"",p="";try{p=new URL(a,location.href).searchParams.get("page")||"";}catch(x){}'
        . 'if(a&&a.charAt(0)!=="#"&&p&&p!==new URL(location.href).searchParams.get("page"))open(a);else say("data-form");}'
        . 'document.addEventListener("click",function(e){if(!e.target.closest)return;'
        . 'var b=e.target.closest("[data-pg-preview-cart]"),a;'
        . 'if(b){stop(e);a=b.getAttribute("data-pg-preview-cart");if(a&&a!=="#")open(a);else say("data-text");return;}'
        . 'b=e.target.closest("button,input");'
        . 'if(!b||!/^(submit|image)$/.test(b.type)||!(b.form||b.getAttribute("type")))return;stop(e);send(b.form);},true);'
        . 'document.addEventListener("keydown",function(e){var i=e.target;'
        . 'if(e.key!=="Enter"||e.isComposing||i.tagName!=="INPUT"||/^(button|submit|reset|image|file|color)$/.test(i.type)||!(i.form||i.closest("[data-pg-preview-form]")))return;'
        . 'stop(e);send(i.form);},true);})();</script>';
    if (strpos($html, 'data-pg-preview-shown') === false) return $foot;
    // A field shown only for some answers: its row (the largest box around
    // it with no other field in it) is hidden while its rule does not hold,
    // as pg_cf_validation_script() does on the site.
    return $foot . '<script>' . pg_cf_rules_script_source() . '(function(){var key=function(c){return(c.name||"").replace(/\[\]$/,"").trim().toLowerCase();};'
        . 'Array.prototype.forEach.call(document.querySelectorAll("[data-pg-preview-form]"),function(box){'
        . 'var all=Array.prototype.slice.call(box.querySelectorAll("input,select,textarea")),some=all.filter(function(c){return c.hasAttribute("data-pg-preview-shown");});'
        . 'if(!some.length)return;'
        . 'var rows=some.map(function(c){var row=c,p=c.parentElement;while(p&&p!==box&&!all.some(function(o){return key(o)!==key(c)&&p.contains(o);})){row=p;p=p.parentElement;}return row;});'
        . 'var sync=function(){some.forEach(function(c){c.disabled=false;});some.forEach(function(c,i){var v={};'
        . 'all.forEach(function(o){var k=key(o);if(!k)return;v[k]=v[k]||[];if(o.disabled||(/^(radio|checkbox)$/.test(o.type)&&!o.checked))return;'
        . 'if(o.tagName==="SELECT")Array.prototype.forEach.call(o.selectedOptions,function(p){v[k].push(p.value);});else v[k].push(o.value);});'
        . 'rows[i].hidden=c.disabled=PgFormRules.ruleHolds(JSON.parse(c.getAttribute("data-pg-preview-shown")),v)===false;});};'
        . 'box.addEventListener("change",sync);box.addEventListener("input",sync);sync();});})();</script>';
}
