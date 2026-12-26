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
	// If there are pending or upsell offers, then show them.
	
	if ($number_of_special_offers):
	
	?>
<h2>
	<?=h($number_of_special_offers > 1 ? lang('Special Offers') : lang('Special Offer'))?>
</h2>
<?php
	// If there are pending offers, then start form
	
	if ($pending_offers):
	
	?>
<form <?=$attributes?>>
	<?php endif ?>
	<?php if ($number_of_special_offers > 1): ?>
	<ul class="form-inline">
		<?php else: ?>
		<div class="form-inline">
			<?php endif ?>
			<?php foreach($pending_offers as $offer): ?>
			<?php foreach($offer['offer_actions'] as $action): ?>
			<?php
				// The <p> adds necessary vertical spacing between li's
				
				// so that buttons do not touch.
				
				if ($number_of_special_offers > 1):
				
				?>
			<li>
				<p>
					<?php endif ?>
				<div class="form-group">
					<label>
					<?=h($offer['description'])?>
					<?php
						// If this offer has multiple actions that add a product, then also
						
						// show action name, so the customer will understand what action does.
						
						if ($offer['multiple_actions']):
						
						?>
					(<?=h($action['name'])?>)
					<?php endif ?>
					<?php
						// Add some spacing between the description
						
						// and the fields that follow.
						
						?>
					&nbsp;
					</label>
				</div>
				<?php
					// If this action needs the customer to select a recipient,
					
					// then show recipient fields.
					
					if ($action['recipient']):
					
					?>
				<div class="form-group">
					<label for="pending_offer_<?=$offer['id']?>_<?=$action['id']?>_ship_to"><?=h(lang('Ship to'))?></label>
					<select name="pending_offer_<?=$offer['id']?>_<?=$action['id']?>_ship_to" id="pending_offer_<?=$offer['id']?>_<?=$action['id']?>_ship_to" class="form-control"></select>
				</div>
				<?php
					// If add name is allowed for this action, then show field.
					
					// Some actions require certain recipients, so the add name
					
					// is not allowed in those cases.
					
					if ($action['add_name']):
					
					?>
				<div class="form-group">
					<input type="text" name="pending_offer_<?=$offer['id']?>_<?=$action['id']?>_add_name" id="pending_offer_<?=$offer['id']?>_<?=$action['id']?>_add_name" class="form-control" placeholder="<?=h(lang('or add name'))?>">
				</div>
				<?php endif ?>
				<?php endif ?>
				<div class="form-group">
					<button type="submit" name="add_pending_offer_<?=$offer['id']?>_<?=$action['id']?>" class="btn btn-primary btn-sm">
					<?=h(lang('Add'))?>
					</button>
				</div>
				<?php if ($number_of_special_offers > 1): ?>
				</p>
			</li>
			<?php endif ?>
			<?php endforeach ?>
			<?php endforeach ?>
			<?php foreach($upsell_offers as $offer): ?>
			<?php
				// The <p> adds necessary vertical spacing between li's
				
				// so that buttons do not touch.
				
				if ($number_of_special_offers > 1):
				
				?>
			<li>
				<p>
					<?php endif ?>
				<div class="form-group">
					<label>
					<?php if ($offer['upsell_message']): ?>
					<?=h($offer['upsell_message'])?>
					<?php else: ?>
					<?=h($offer['description'])?>
					<?php endif ?>
					</label>
				</div>
				<?php if ($offer['upsell_action_url']): ?>
				<div class="form-group">
					<a href="<?=h($offer['upsell_action_url'])?>" class="btn btn-default btn-secondary btn-sm">
					<?=h($offer['upsell_action_button_label'])?>
					</a>
				</div>
				<?php endif ?>
				<?php if ($number_of_special_offers > 1): ?>
				</p>
			</li>
			<?php endif ?>
			<?php endforeach ?>
			<?php if ($number_of_special_offers > 1): ?>
	</ul>
	<?php else: ?>
	</div>
	<?php endif ?>
	<?php
		// If there are pending offers, then close form
		
		if ($pending_offers):
		
		?>
	<?=$pending_system // Required hidden fields (do not remove) ?>
</form>
<?php endif ?>
<?php endif ?>
<?php
	// If quick add is enabled, then show that area.
	
	if ($quick_add):
	
	?>
<?php if ($quick_add['label']): ?>
<h2><?=h($quick_add['label'])?></h2>
<?php endif ?>
<form <?=$attributes?>>
	<div class="form-group">
		<label for="quick_add_product_id"><?=h(lang('Item'))?></label>
		<select name="quick_add_product_id" id="quick_add_product_id" class="form-control"></select>
	</div>
	<?php
		// The ids on the various container rows below allows the JS to
		
		// dynamically show and hide rows based on the product that is selected.
		
		?>
	<?php if ($quick_add['recipient']): ?>
	<div id="quick_add_ship_to_row" class="form-group">
		<label for="quick_add_ship_to"><?=h(lang('Ship to'))?></label>
		<select name="quick_add_ship_to" id="quick_add_ship_to" class="form-control"></select>
	</div>
	<div id="quick_add_add_name_row" class="form-group">
		<label for="quick_add_add_name"><?=h(lang('or add name'))?></label>
		<input type="text" name="quick_add_add_name" id="quick_add_add_name" class="form-control" placeholder="<?=h(lang('Example: Tom'))?>">
	</div>
	<?php endif ?>
	<?php if ($quick_add['quantity']): ?>
	<div id="quick_add_quantity_row" class="form-group">
		<label for="quick_add_quantity"><?=h(lang('Qty'))?></label>
		<input type="text" inputmode="numeric" autocomplete="off" name="quick_add_quantity" id="quick_add_quantity" class="form-control">
	</div>
	<?php endif ?>
	<?php if ($quick_add['amount']): ?>
	<div id="quick_add_amount_row" class="form-group">
		<label for="quick_add_amount"><?=h(lang('Amount'))?></label>
		<div class="input-group">
			<span class="input-group-addon"><?=$currency_symbol?></span>
			<input type="text" inputmode="decimal" autocomplete="off" name="quick_add_amount" id="quick_add_amount" class="form-control">
			<?php if ($currency_code): ?>
			<span class="input-group-addon"><?=h($currency_code)?></span>
			<?php endif ?>
		</div>
	</div>
	<?php endif ?>
	<?php if ($quick_add['available_products']): ?>
	<div class="form-group">
		<button type="submit" class="btn btn-default btn-secondary btn-sm">
		<?=h(lang('Add'))?>
		</button>
	</div>
	<?php endif ?>
	<?=$quick_add['system'] // Required hidden fields and JS (do not remove) ?>
</form>
<?php endif ?>
<?php
	// If there are no recipients in the order, then show message.
	
	if (!$recipients):
	
	?>
<p><strong><?=h(lang('No items have been added.'))?></strong></p>
<?php
	// Otherwise there is at least one recipient, so show items.
	
	else:
	
	?>
<form <?=$attributes?>>
	<?php
		// If there are recurring items, then show heading to
		
		// differentiate "Today's Charges" from the "Recurring Charges".
		
		if ($recurring_items):
		
		?>
	<h2><?=h(lang('Today\'s Charges'))?></h2>
	<?php endif ?>
	<?php
		// If there are nonrecurring items, then place items in a column.
		
		if ($nonrecurring_items):
		
		?>
	<div class="row">
		<div class="col-lg-9">
			<table class="table mobile_stacked">
				<?php foreach($recipients as $recipient): ?>
				<?php
					// If this recipient has an item in nonrecurring transaction
					
					// then show this recipient and its items.
					
					if ($recipient['in_nonrecurring']):
					
					?>
				<?php
					// If multi-recipient shipping is enabled and this is a shipping
					
					// recipient, then show ship to heading.
					
					if ($recipient['ship_to_heading']):
					
					?>
				<tr>
					<td colspan="6">
						<?=h(lang('Ship to'))?> <strong><?=h($recipient['ship_to_name'])?></strong>
					</td>
				</tr>
				<?php endif ?>
				<tr>
					<th><?=h(lang('Item'))?></th>
					<th><?=h(lang('Description'))?></th>
					<th class="text-center">
						<?php if ($recipient['non_donations_in_nonrecurring']): ?>
						<?=h(lang('Qty'))?>
						<?php endif ?>
					</th>
					<th class="text-right">
						<?php if ($recipient['non_donations_in_nonrecurring']): ?>
						<?=h(lang('Price'))?>
						<?php endif ?>
					</th>
					<th class="text-right"><?=h(lang('Amount'))?></th>
					<th></th>
				</tr>
				<?php foreach($recipient['items'] as $item): ?>
				<?php
					// If this item is in nonrecurring transaction then show it.
					
					if ($item['in_nonrecurring']):
					
					?>
				<tr>
					<td>
						<span class="visible-xs-inline"><?=h(lang('Item'))?>:</span>
						<?=h($item['name'])?>
					</td>
					<td>
						<?php
							// Use the page property to determine whether the
							
							// full or short description should be shown.
							
							if ($product_description_type == 'full_description'):
							
							?>
						<?php
							// If this item has an image, then start row structure
							
							// and output column for image.
							
							if ($item['image_url']):
							
							?>
						<div class="row">
							<div class="col-md-6">
								<?php
									// The containers around the image fixes Firefox
									
									// issue with responsive images in tables.
									
									?>
								<div class="responsive_table_image_1">
									<div class="responsive_table_image_2">
										<img src="<?=h($item['image_url'])?>" class="img-responsive img-fluid center-block">
									</div>
								</div>
							</div>
							<div class="col-md-6">
								<?php endif ?>                                            
								<span style="font-weight:bold"><?=h($item['short_description'])?></span>
								<?=$item['full_description']?>
								<?php else: ?>
								<?=h($item['short_description'])?>
								<?php endif ?>
								<?php if ($item['show_out_of_stock_message']): ?>
								<?=$item['out_of_stock_message']?>
								<?php endif ?>
								<?php if ($item['preorder_label']): ?>
								<div class="preorder_label" style="font-weight: bold"><?=h($item['preorder_label'])?></div>
								<?php endif ?>
								<?php if ($item['customer_quantity_label']): ?>
								<div class="customer_quantity_label"><?=h($item['customer_quantity_label'])?></div>
								<?php endif ?>
								<?php if ($item['calendar_event']): ?>
								<p>
									<?=h($item['calendar_event']['name'])?><br>
									<?=$item['calendar_event']['date_and_time_range']?>
								</p>
								<?php endif ?>
								<?php
									// If there was an image shown for this item,
									
									// then close column and row structure.
									
									if (
									
									    $item['image_url']
									
									    and ($product_description_type == 'full_description')
									
									):
									
									?>
							</div>
						</div>
						<?php endif ?>
						<?php
							// If the recurring schedule is editable
							
							// by the customer, then show fields.
							
							if ($item['recurring_schedule']):
							
							?>
						<fieldset>
							<legend><?=h(lang('Payment Schedule'))?></legend>
							<div class="form-group">
								<label for="recurring_payment_period_<?=$item['id']?>">
								<?=h(lang('Frequency'))?>*
								</label>
								<select name="recurring_payment_period_<?=$item['id']?>" id="recurring_payment_period_<?=$item['id']?>" class="form-control"></select>
							</div>
							<div class="form-group">
								<label for="recurring_number_of_payments_<?=$item['id']?>">
								<?=h(lang('Number of Payments'))?><?php if ($number_of_payments_required): ?>*<?php endif ?>
								</label>
								<input type="text" inputmode="numeric" autocomplete="off" name="recurring_number_of_payments_<?=$item['id']?>" id="recurring_number_of_payments_<?=$item['id']?>" class="form-control">
								<p class="help-block">
									<?=$number_of_payments_message?>
								</p>
							</div>
							<?php
								// We only allow the start date to be selected
								
								// for certain payment gateways.
								
								if ($start_date):
								
								?>
							<div class="form-group">
								<label for="recurring_start_date_<?=$item['id']?>">
								<?=h(lang('Start Date'))?>*
								</label>
								<input type="text" name="recurring_start_date_<?=$item['id']?>" id="recurring_start_date_<?=$item['id']?>" class="form-control">
							</div>
							<?php endif ?>
						</fieldset>
						<?php endif ?>
						<?php
							// If this is a gift card, then show fields.
							
							if ($item['gift_card']):
							
							?>
						<?php
							// Show gift card fields for every quantity.
							
							for ($quantity_number = 1; $quantity_number <= $item['number_of_gift_cards']; $quantity_number++):
							
							?>
						<fieldset>
							<legend>
								<?=h(lang('Gift Card'))?>
								<?php if ($item['number_of_gift_cards'] > 1): ?>
								(<?=h(lang(array('string' => '{var:1} of {var:2}', 'vars' => array($quantity_number, $item['number_of_gift_cards']))))?>)
								<?php endif ?>
							</legend>
							<div class="form-group">
								<label>
								<?=h(lang('Amount'))?>
								</label>
								<p class="form-control-static">
									<strong><?=$item['price_info']?></strong>
								</p>
							</div>
							<div class="form-group">
								<label for="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_recipient_email_address">
								<?=h(lang('Recipient Email'))?>*
								</label>
								<input type="email" name="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_recipient_email_address" id="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_recipient_email_address" class="form-control" placeholder="recipient@example.com">
							</div>
							<div class="form-group">
								<label for="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_from_name">
								<?=h(lang('Your Name'))?>
								</label>
								<input type="text" name="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_from_name" id="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_from_name" class="form-control" placeholder="<?=h(lang('Your name that will appear in the email.'))?>">
								<p class="help-block">
									(<?=h(lang('leave blank if you want to be anonymous'))?>)
								</p>
							</div>
							<div class="form-group">
								<label for="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_message">
								<?=h(lang('Message'))?>
								</label>
								<textarea name="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_message" id="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_message" rows="3" class="form-control" placeholder="<?=h(lang('The message that will appear in the email.'))?>"></textarea>
							</div>
							<div class="form-group">
								<label for="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_delivery_date">
								<?=h(lang('Delivery Date'))?>
								</label>
								<input type="text" name="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_delivery_date" id="order_item_<?=$item['id']?>_quantity_number_<?=$quantity_number?>_gift_card_delivery_date" class="form-control" placeholder="<?=h(lang('Date the gift card e-mail should be sent.'))?>">
							</div>
						</fieldset>
						<?php endfor ?>
						<?php endif ?>
						<?php
							// If this item has a product form,
							
							// then show form.
							
							if ($item['form']):
							
							?>
						<?=render(array(
							'template' => 'product_form.php',
							
							'item' => $item
							
							))?>
						<?php endif ?>
					</td>
					<td class="text-center">
						<?php
							// If the item is not a donation then show quantity.
							
							if ($item['selection_type'] != 'donation'):
							
							?>
						<?php
							// If the item was added by an offer,
							
							// then just show uneditable quantity amount.
							
							if ($item['added_by_offer']):
							
							?>
						<?=pg_format_number($item['quantity'], 0)?>
						<?php
							// Otherwise the item was not added by an offer
							
							// so allow customer to change quantity.
							
							else:
							
							?>
						<div class="form-group">
							<label for="quantity[<?=$item['id']?>]" class="visible-xs-inline-block">
							<?=h(lang('Qty'))?>
							</label>
							<input type="text" inputmode="numeric" autocomplete="off" name="quantity[<?=$item['id']?>]" id="quantity[<?=$item['id']?>]" aria-label="<?=h(lang('Quantity'))?>: <?=h($item['short_description'])?>" class="form-control" style="min-width: 5em">
						</div>
						<?php endif ?>
						<?php endif ?>
					</td>
					<td class="text-right">
						<?php if ($item['selection_type'] != 'donation'): ?>
						<span class="visible-xs-inline"><?=h(lang('Price'))?>:</span>
						<?=$item['price_info']?>
						<?php endif ?>
					</td>
					<td class="text-right">
						<?php if ($item['selection_type'] == 'donation'): ?>
						<div class="form-group">
							<label for="donations[<?=$item['id']?>]" class="visible-xs-inline-block">
							<?=h(lang('Amount'))?>
							</label>
							<div class="input-group">
								<span class="input-group-addon">
								<?=$currency_symbol?>
								</span>
								<input type="text" inputmode="decimal" autocomplete="off" name="donations[<?=$item['id']?>]" id="donations[<?=$item['id']?>]" aria-label="<?=h(lang('Amount'))?>: <?=h($item['short_description'])?>" class="form-control" style="min-width: 6em">
								<?php if ($currency_code): ?>
								<span class="input-group-addon">
								<?=h($currency_code)?>
								</span>
								<?php endif ?>
							</div>
						</div>
						<?php else: ?>
						<span class="visible-xs-inline"><?=h(lang('Amount'))?>:</span>
						<?=$item['amount_info']?>
						<?php endif ?>
					</td>
					<td class="text-center">
						<a href="<?=h($item['remove_url'])?>" class="btn btn-default btn-secondary btn-sm" title="<?=h(lang('Remove'))?>">
						<span class="glyphicon glyphicon-remove"></span>
						</a>
					</td>
				</tr>
				<?php endif ?>
				<?php endforeach ?>
				<?php endif ?>
				<?php endforeach ?>
			</table>
		</div>
		<div class="col-lg-3">
			<?php endif ?>
			<h3><?=h(lang('Totals'))?></h3>
			<table class="table">
				<tr>
					<th scope="row" class="text-right" style="width: 100%"><?=h(lang('Subtotal'))?>:</th>
					<td class="text-right"><?=$subtotal_info?></td>
				</tr>
				<?php
					// If there is a discount then show discount and total.
					
					if ($discount_info):
					
					?>
				<tr>
					<th scope="row" class="text-right"><?=h(lang('Discount'))?>:</th>
					<td class="text-right">-<?=$discount_info?></td>
				</tr>
				<tr>
					<th scope="row" class="text-right"><?=h(lang('Total'))?>:</th>
					<td class="text-right"><?=$total_info?></td>
				</tr>
				<?php endif ?>
			</table>
			<?php
				// If there are taxable or shippable items, then show disclaimer
				
				// about how total does not include those charges yet.
				
				if ($taxable_items or $shippable_items):
				
				?>
			<p class="text-muted">
				<small>
				<?php if ($taxable_items && $shippable_items): ?>
				<?=h(lang('Does not include taxes and shipping charges which will be calculated during checkout.'))?>
				<?php elseif ($taxable_items): ?>
				<?=h(lang('Does not include taxes which will be calculated during checkout.'))?>
				<?php elseif ($shippable_items): ?>
				<?=h(lang('Does not include shipping charges which will be calculated during checkout.'))?>
				<?php endif ?>
				</small>
			</p>
			<?php endif ?>
			<?php if ($show_special_offer_code): ?>
			<div class="form-group">
				<?php if ($special_offer_code_label): ?>
				<label for="special_offer_code"><?=h($special_offer_code_label)?></label>
				<?php endif ?>
				<input type="text" name="special_offer_code" id="special_offer_code" class="form-control">
				<?php if ($special_offer_code_message): ?>
				<p class="help-block">
					<?=h($special_offer_code_message)?>
				</p>
				<?php endif ?>
			</div>
			<?php endif ?>
			<?php if ($applied_offers): ?>
			<h3>
				<?=h($number_of_applied_offers > 1 ? lang('Applied Offers') : lang('Applied Offer'))?>
			</h3>
			<?php if ($number_of_applied_offers > 1): ?>
			<ul>
				<?php else: ?>
				<p>
					<?php endif ?>
					<?php foreach($applied_offers as $offer): ?>
					<?php if ($number_of_applied_offers > 1): ?>
				<li>
					<?php endif ?>
					<strong><em><?=h($offer['description'])?></em></strong>
					<?php if ($number_of_applied_offers > 1): ?>
				</li>
				<?php endif ?>
				<?php endforeach ?>
				<?php if ($number_of_applied_offers > 1): ?>
			</ul>
			<?php else: ?>
			</p>
			<?php endif ?>
			<?php endif ?>
			<?php if ($offline_payment_allowed): ?>
			<div class="checkbox">
				<label>
				<input type="checkbox" name="offline_payment_allowed" value="1">
				<?=lang(array('string' => 'Allow offline payment option for this {var:1} (and click update to apply).', 'vars' => array(h($shopping_cart_label))))?>
				</label>
			</div>
			<?php endif ?>
			<div class="form-group">
				<?php
					// formnovalidate prevents browser from validating fields
					
					// (e.g. required fields) when update button is clicked.
					
					// This allows customer to partially complete and update cart.
					
					// Browser validation will only occur for checkout button.
					
					?>
				<button type="submit" name="submit_update" class="btn btn-default btn-secondary" formnovalidate>
				<?=h($update_button_label)?>
				</button>
				<button type="submit" name="submit_checkout" class="btn btn-primary">
				<?=h($checkout_button_label)?>
				</button>
			</div>
			<p class="help-block text-muted">
				<small><?=lang(array('string' => 'Click the {var:1} button to update totals, or click the {var:2} button to update totals and complete your order on our secure server.', 'vars' => array(h($update_button_label), h($checkout_button_label))))?></small>
			</p>
			<?php
				// If there are nonrecurring items, then close column and row.
				
				if ($nonrecurring_items):
				
				?>
		</div>
	</div>
	<?php endif ?>
	<?php if ($recurring_items): ?>
	<h2><?=h(lang('Recurring Charges'))?></h2>
	<div class="row">
		<div class="col-lg-9">
			<table class="table mobile_stacked">
				<?php foreach($recipients as $recipient): ?>
				<?php
					// If this recipient has an item for recurring transaction
					
					// then show this recipient and its items.
					
					if ($recipient['in_recurring']):
					
					?>
				<?php
					// If multi-recipient shipping is enabled and this is a shipping
					
					// recipient, then show ship to heading.
					
					if ($recipient['ship_to_heading']):
					
					?>
				<tr>
					<td colspan="7">
						<?=h(lang('Ship to'))?> <strong><?=h($recipient['ship_to_name'])?></strong>
					</td>
				</tr>
				<?php endif ?>
				<tr>
					<th><?=h(lang('Item'))?></th>
					<th><?=h(lang('Description'))?></th>
					<th><?=h(lang('Frequency'))?></th>
					<th class="text-center">
						<?php if ($recipient['non_donations_in_recurring']): ?>
						<?=h(lang('Qty'))?>
						<?php endif ?>
					</th>
					<th class="text-right">
						<?php if ($recipient['non_donations_in_recurring']): ?>
						<?=h(lang('Price'))?>
						<?php endif ?>
					</th>
					<th class="text-right"><?=h(lang('Amount'))?></th>
					<th></th>
				</tr>
				<?php foreach($recipient['items'] as $item): ?>
				<?php
					// If this item is in recurring transaction then show it.
					
					if ($item['in_recurring']):
					
					?>
				<tr>
					<td>
						<span class="visible-xs-inline"><?=h(lang('Item'))?>:</span>
						<?=h($item['name'])?>
					</td>
					<td>
						<?php
							// Use the page property to determine whether the
							
							// full or short description should be shown.
							
							if ($product_description_type == 'full_description'):
							
							?>
						<?php
							// If this item has an image, then start row structure
							
							// and output column for image.
							
							if ($item['image_url']):
							
							?>
						<div class="row">
							<div class="col-md-6">
								<?php
									// The containers around the image fixes Firefox
									
									// issue with responsive images in tables.
									
									?>
								<div class="responsive_table_image_1">
									<div class="responsive_table_image_2">
										<img src="<?=h($item['image_url'])?>" class="img-responsive img-fluid center-block">
									</div>
								</div>
							</div>
							<div class="col-md-6">
								<?php endif ?>
								<span style="font-weight:bold"><?=h($item['short_description'])?></span>
								<?=$item['full_description']?>
								<?php else: ?>
								<?=h($item['short_description'])?>
								<?php endif ?>
								<?php if ($item['show_out_of_stock_message']): ?>
								<?=$item['out_of_stock_message']?>
								<?php endif ?>
								<?php if ($item['preorder_label']): ?>
								<div class="preorder_label" style="font-weight: bold"><?=h($item['preorder_label'])?></div>
								<?php endif ?>
								<?php if ($item['customer_quantity_label']): ?>
								<div class="customer_quantity_label"><?=h($item['customer_quantity_label'])?></div>
								<?php endif ?>
								<?php if ($item['calendar_event']): ?>
								<p>
									<?=h($item['calendar_event']['name'])?><br>
									<?=$item['calendar_event']['date_and_time_range']?>
								</p>
								<?php endif ?>
								<?php
									// If there was an image shown for this item,
									
									// then close column and row structure.
									
									if (
									
									    $item['image_url']
									
									    and ($product_description_type == 'full_description')
									
									):
									
									?>
							</div>
						</div>
						<?php endif ?>
						<?php
							// If the recurring schedule is editable
							
							// by the customer, and this item does not
							
							// appear in the nonrecurring area,
							
							// then show fields.
							
							if (
							
							    $item['recurring_schedule']
							
							    and !$item['in_nonrecurring']
							
							):
							
							?>
						<fieldset>
							<legend><?=h(lang('Payment Schedule'))?></legend>
							<div class="form-group">
								<label for="recurring_payment_period_<?=$item['id']?>">
								<?=h(lang('Frequency'))?>*
								</label>
								<select name="recurring_payment_period_<?=$item['id']?>" id="recurring_payment_period_<?=$item['id']?>" class="form-control"></select>
							</div>
							<div class="form-group">
								<label for="recurring_number_of_payments_<?=$item['id']?>">
								<?=h(lang('Number of Payments'))?><?php if ($number_of_payments_required): ?>*<?php endif ?>
								</label>
								<input type="text" inputmode="numeric" autocomplete="off" name="recurring_number_of_payments_<?=$item['id']?>" id="recurring_number_of_payments_<?=$item['id']?>" class="form-control">
								<p class="help-block">
									<?=$number_of_payments_message?>
								</p>
							</div>
							<?php
								// We only allow the start date to be selected
								
								// for certain payment gateways.
								
								if ($start_date):
								
								?>
							<div class="form-group">
								<label for="recurring_start_date_<?=$item['id']?>">
								<?=h(lang('Start Date'))?>*
								</label>
								<input type="text" name="recurring_start_date_<?=$item['id']?>" id="recurring_start_date_<?=$item['id']?>" class="form-control">
							</div>
							<?php endif ?>
						</fieldset>
						<?php endif ?>
						<?php
							// If this item has a product form,
							
							// and this item does not appear
							
							// in nonrecurring area, then show form.
							
							if (
							
							    $item['form']
							
							    and !$item['in_nonrecurring']
							
							):
							
							?>
						<?=render(array(
							'template' => 'product_form.php',
							
							'item' => $item
							
							))?>
						<?php endif ?>
					</td>
					<td>
						<span class="visible-xs-inline"><?=h(lang('Frequency'))?>:</span>
						<?=h($item['payment_period'])?>
					</td>
					<td class="text-center">
						<?php
							// If the item is not a donation then show quantity.
							
							if ($item['selection_type'] != 'donation'):
							
							?>
						<?php
							// If the item was added by an offer,
							
							// or was already shown in nonrecurring area,
							
							// then just show uneditable quantity amount,
							
							// (i.e. don't allow customer to change quantity).
							
							if ($item['added_by_offer'] or $item['in_nonrecurring']):
							
							?>
						<?=pg_format_number($item['quantity'], 0)?>
						<?php
							// Otherwise allow customer to change quantity.
							
							else:
							
							?>
						<div class="form-group">
							<label for="quantity[<?=$item['id']?>]" class="visible-xs-inline-block">
							<?=h(lang('Qty'))?>
							</label>
							<input type="text" inputmode="numeric" autocomplete="off" name="quantity[<?=$item['id']?>]" id="quantity[<?=$item['id']?>]" aria-label="<?=h(lang('Quantity'))?>: <?=h($item['short_description'])?>" class="form-control" style="min-width: 5em">
						</div>
						<?php endif ?>
						<?php endif ?>
					</td>
					<td class="text-right">
						<?php if ($item['selection_type'] != 'donation'): ?>
						<span class="visible-xs-inline"><?=h(lang('Price'))?>:</span>
						<?=$item['price_info']?>
						<?php endif ?>
					</td>
					<td class="text-right">
						<?php
							// If the item is a donation and it is not
							
							// already listed in nonrecurring area,
							
							// then allow customer to edit amount.
							
							if (
							
							    ($item['selection_type'] == 'donation')
							
							    and !$item['in_nonrecurring']
							
							):
							
							?>
						<div class="form-group">
							<label for="donations[<?=$item['id']?>]" class="visible-xs-inline-block">
							<?=h(lang('Amount'))?>
							</label>
							<div class="input-group">
								<span class="input-group-addon">
								<?=$currency_symbol?>
								</span>
								<input type="text" inputmode="decimal" autocomplete="off" name="donations[<?=$item['id']?>]" id="donations[<?=$item['id']?>]" aria-label="<?=h(lang('Amount'))?>: <?=h($item['short_description'])?>" class="form-control" style="min-width: 6em">
								<?php if ($currency_code): ?>
								<span class="input-group-addon">
								<?=h($currency_code)?>
								</span>
								<?php endif ?>
							</div>
						</div>
						<?php else: ?>
						<span class="visible-xs-inline"><?=h(lang('Amount'))?>:</span>
						<?=$item['amount_info']?>
						<?php endif ?>
					</td>
					<td class="text-center">
						<?php
							// If the item is not already listed in
							
							// nonrecurring area, then show remove button.
							
							// We don't want multiple remove buttons
							
							// for the same item that could confuse customer.
							
							if (!$item['in_nonrecurring']):
							
							?>
						<a href="<?=h($item['remove_url'])?>" class="btn btn-default btn-secondary btn-sm" title="<?=h(lang('Remove'))?>">
						<span class="glyphicon glyphicon-remove"></span>
						</a>
						<?php endif ?>
					</td>
				</tr>
				<?php endif ?>
				<?php endforeach ?>
				<?php endif ?>
				<?php endforeach ?>
			</table>
		</div>
		<div class="col-lg-3">
			<h3><?=h(lang('Totals'))?></h3>
			<table class="table">
				<?php
					// Loop through the payment periods in order to
					
					// show a subtotal for each one.
					
					foreach($payment_periods as $payment_period):
					
					?>
				<tr>
					<th scope="row" class="text-right" style="width: 100%">
						<?=h($payment_period['name'])?> <?=h(lang('Subtotal'))?>:
					</th>
					<td class="text-right"><?=$payment_period['subtotal_info']?></td>
				</tr>
				<?php endforeach ?>
			</table>
		</div>
	</div>
	<?php endif ?>
	<?=$system // Required hidden fields and JS (do not remove) ?>
</form>
<p class="text-muted">
	<small>
	<?=lang(array('string' => 'This {var:1} has been saved. To retrieve this {var:1} at a later time, please use this link:', 'vars' => array(h($shopping_cart_label))))?><br>
	<a href="<?=h($retrieve_order_url)?>"><?=h($retrieve_order_url)?></a>
	</small>
</p>
<?php endif ?>
<?php if ($currency): ?>
<form <?=$currency_attributes?>>
	<div class="form-group">
		<label for="currency_id" class="sr-only"><?=h(lang('Currency'))?></label>
		<select name="currency_id" id="currency_id" class="form-control"></select>
	</div>
	<?=$currency_system // Required hidden fields and JS (do not remove) ?>
</form>
<?php endif ?>