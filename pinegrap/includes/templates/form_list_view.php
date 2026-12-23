<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// This file is a view partial. It is required from a page that has already run
// init.php and it depends on the constants and variables that bootstrap sets up.
// Requested directly over the web it runs with none of them and dies on the first
// constant it touches -- which is exactly how it turned up in the error log.
if (!defined('PG_INIT_LOADED')) {
    http_response_code(403);
    exit;
}
?>
<?=$messages?>
<?php
	// If browse or search is enabled, then show form.
	
	if ($browse or $search):
	
	?>
<form
	<?=$attributes?>
	class="
	browse_and_search_form
	page_<?=$page_id?>
	<?php if ($browse): ?>
	browse_enabled
	<?php endif ?>
	<?php if ($browse_expanded): ?>
	browse_expanded
	<?php endif ?>
	<?php if ($search): ?>
	simple_search
	<?php endif ?>
	<?php if ($query != ''): ?>
	simple_active
	<?php endif ?>
	<?php if ($search_advanced): ?>
	advanced_enabled
	<?php endif ?>
	<?php if ($search_advanced_expanded): ?>
	advanced_expanded
	<?php endif ?>
	"
	>
	<?php
	// Markup read by Bootstrap 3 and 5.3.8 alike: the input-group-btn
	// spans lay out Bootstrap 3's table group, the names beside them
	// (mb-3, form-select, h-100, rounded-*) are 5.3.8's and unknown to 3,
	// and the icons are inline SVG, so no icon font has to be loaded.
	?>
	<div class="row">
		<?php if ($browse): ?>
		<div class="col-sm-6">
			<div class="form-group mb-3 input-group">
				<select
					id="<?=$page_id?>_browse_field_id"
					name="<?=$page_id?>_browse_field_id"
					aria-label="<?=h(lang('Browse'))?>"
					class="form-control form-select"
					></select>
				<span
					class="browse_toggle input-group-btn"
					title="<?=h(lang('Remove Browse'))?>"
					<?php if (!$browse_expanded): ?>
					style="display: none"
					<?php endif ?>
					>
				<button
					type="button"
					class="btn btn-default btn-secondary h-100 rounded-start-0"
					aria-label="<?=h(lang('Remove Browse'))?>"
					>
				<svg width="1em" height="1em" viewBox="0 0 16 16" fill="currentColor" style="vertical-align: -.125em" aria-hidden="true" focusable="false"><path d="M4 8a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 0 1h-7A.5.5 0 0 1 4 8"/></svg>
				</button>
				</span>
			</div>
		</div>
		<?php endif ?>
		<?php if ($search): ?>
		<div class="col-sm-6">
			<div class="form-group mb-3 input-group">
				<?php if ($search_advanced): ?>
				<span
					class="advanced_toggle input-group-btn"
					title="<?=h($search_advanced_expanded ? lang('Remove Advanced Search') : lang('Add Advanced Search'))?>"
					>
				<button
					type="button"
					class="btn btn-default btn-secondary h-100 rounded-end-0"
					aria-label="<?=h($search_advanced_expanded ? lang('Remove Advanced Search') : lang('Add Advanced Search'))?>"
					>
				<span class="expand_label"
					<?php if ($search_advanced_expanded): ?>
					style="display: none"
					<?php endif ?>
					><svg width="1em" height="1em" viewBox="0 0 16 16" fill="currentColor" style="vertical-align: -.125em" aria-hidden="true" focusable="false"><path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4"/></svg></span>
				<span class="collapse_label"
					<?php if (!$search_advanced_expanded): ?>
					style="display: none"
					<?php endif ?>
					><svg width="1em" height="1em" viewBox="0 0 16 16" fill="currentColor" style="vertical-align: -.125em" aria-hidden="true" focusable="false"><path d="M4 8a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 0 1h-7A.5.5 0 0 1 4 8"/></svg></span>
				</button>
				</span>
				<?php endif ?>
				<input
					type="search"
					id="<?=$page_id?>_query"
					name="<?=$page_id?>_query"
					class="form-control"
					<?php if ($search_label): ?>
					placeholder="<?=h($search_label)?>"
					<?php endif ?>
					>
				<span class="input-group-btn d-flex">
				<button
					type="submit"
					name="<?=$page_id?>_submit"
					class="btn btn-default btn-secondary h-100 <?=($query != '') ? 'rounded-0' : 'rounded-start-0'?>"
					<?php if ($search_label): ?>
					title="<?=h($search_label)?>"
					<?php endif ?>
					aria-label="<?=h(($search_label != '') ? $search_label : lang('Search'))?>"
					>
				<svg width="1em" height="1em" viewBox="0 0 16 16" fill="currentColor" style="vertical-align: -.125em" aria-hidden="true" focusable="false"><path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0"/></svg>
				</button>
				<?php if ($query != ''): ?>
				<button
					type="submit"
					name="<?=$page_id?>_simple_clear"
					class="btn btn-default btn-secondary h-100 rounded-start-0"
					title="<?=h(lang('Clear'))?>"
					aria-label="<?=h(lang('Clear'))?>"
					>
				<svg width="1em" height="1em" viewBox="0 0 16 16" fill="currentColor" style="vertical-align: -.125em" aria-hidden="true" focusable="false"><path d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708"/></svg>
				</button>
				<?php endif ?>
				</span>                
			</div>
		</div>
		<?php endif ?>
	</div>
	<?php if ($browse): ?>
	<?php foreach($browse_fields as $field): ?>
	<div
		class="browse_filter_container field_<?=$field['id']?>"
		<?php if (!$field['current']): ?>
		style="display: none"
		<?php endif ?>
		>
		<ul
			class="list-unstyled"
			style="
			column-count: <?=$field['number_of_columns']?>;
			-moz-column-count: <?=$field['number_of_columns']?>;
			-webkit-column-count: <?=$field['number_of_columns']?>
			"
			>
			<?php foreach($field['filters'] as $filter): ?>
			<li
				<?php if ($filter['current']): ?>
				class="current"
				<?php endif ?>
				>
				<a href="<?=h($filter['url'])?>">
				<?php if ($filter['current']): ?>
				<strong>
				<?php endif ?>
				<?=h($filter['name'])?>
				<?php if ($filter['current']): ?>
				</strong>
				<?php endif ?>
				</a>
			</li>
			<?php endforeach ?>
		</ul>
	</div>
	<?php endforeach ?>
	<?php endif ?>
	<?php if ($search_advanced): ?>
	<div
		class="advanced"
		<?php if (!$search_advanced_expanded): ?>
		style="display: none"
		<?php endif ?>
		>
		<?=$search_advanced_content?>
	</div>
	<?php endif ?>
	<!-- Required hidden fields and JS (do not remove) -->
	<?=$system?>
</form>
<?php endif ?>
<?php
	// If the visitor needs to browse or search first, then tell the visitor that.
	
	if ($browse_or_search_required):
	
	?>
<p>
	<strong>
	<?php if ($browse and $search): ?>
	<?=h(lang('You may browse or search above to find results.'))?>
	<?php elseif ($browse): ?>
	<?=h(lang('You may browse above to find results.'))?>
	<?php else: ?>
	<?=h(lang('You may search above to find results.'))?>
	<?php endif ?>
	</strong>
</p>
<?php
	// Otherwise if there are no forms to show, then tell the visitor that.
	
	elseif ($number_of_forms == 0):
	
	?>
<p><strong><?=h(lang('There are no results.'))?></strong></p>
<?php
	// Otherwise, there are forms to show, so output them.
	
	else:
	
	?>
<?php
	// If the visitor has browsed or searched, then show number of results
	
	if ($browse_active or $search_active):
	
	?>
<p>
	<strong>
	<?=h(lang(array('string' => 'Found {var:1} result{suffix:1}.', 'vars' => array(pg_format_number($total_number_of_forms, 0)), 'suffix' => ($total_number_of_forms > 1) ? 's' : '')))?>
	</strong>
</p>
<?php endif ?>
<?=$header?>
<?php foreach($forms as $form): ?>
<div>
	<?=$form['content']?>
</div>
<?php endforeach ?>
<?=$footer?>
<?php
	// If there is more than one page of results, then show pagination.
	
	if ($number_of_pages > 1):
	
	?>
<nav>
	<ul class="pager">
		<?php
			// If this is not the first page, then show previous button.
			
			if ($page_number != 1):
			
			?>
		<li>
			<a href="<?=h($previous_page_url)?>">&laquo; <?=h(lang('Previous'))?></a>
		</li>
		<?php endif ?>
		<li>
			&nbsp;
			<?=h(lang(array('string' => 'Page {var:1} of {var:2}', 'vars' => array(pg_format_number($page_number, 0), pg_format_number($number_of_pages, 0)))))?>
			&nbsp;
		</li>
		<?php
			// If this is not the last page, then show next button.
			
			if ($page_number != $number_of_pages):
			
			?>
		<li>
			<a href="<?=h($next_page_url)?>"><?=h(lang('Next'))?> &raquo;</a>
		</li>
		<?php endif ?>
	</ul>
</nav>
<?php endif ?>
<?php endif ?>