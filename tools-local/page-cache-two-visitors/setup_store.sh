mysql pg_t_store <<Q
INSERT INTO currencies (name,code,symbol,exchange_rate,base) SELECT 'US Dollar','USD','US\$',1.37,0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM currencies WHERE code='USD');
UPDATE products SET inventory=1, inventory_quantity=3 WHERE id=16;
UPDATE products SET inventory=1, inventory_quantity=0, backorder=0, out_of_stock_message='SOLDOUTMSG' WHERE id=17;
UPDATE config SET page_cache_generation=page_cache_generation+1;
Q
