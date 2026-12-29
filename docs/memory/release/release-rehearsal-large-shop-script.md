---
name: release-rehearsal-large-shop-script
description: SQL that adds 200,000 orders, 600,000 order lines and 200,000 recipients to a test shop, to time an update on a large shop; how the round is run again
---

## How is the round run again?
- Install 2026.3.1, or a later version, in a sandbox with a product, save the block as `large_shop.sql`, then `mysql <database> < large_shop.sql` (13 seconds). `@orders` sets the size. The same shop gives the same rows. Never on a real shop.
- Dump it, press Update, read `information_schema.processlist` and the data folder's size every few hundredths of a second. Figures to compare with: `release-rehearsal-large-shop.md`.

```sql
SET NAMES utf8mb4; SET SESSION sql_mode=''; SET @orders=200000;
CREATE TABLE trial_d (d INT PRIMARY KEY); INSERT INTO trial_d VALUES (0),(1),(2),(3),(4),(5),(6),(7),(8),(9);
CREATE TABLE trial_n (n INT PRIMARY KEY);
INSERT INTO trial_n SELECT 1+a.d+10*b.d+100*c.d+1000*e.d+10000*f.d+100000*g.d AS n
 FROM trial_d a,trial_d b,trial_d c,trial_d e,trial_d f,trial_d g HAVING n<=@orders ORDER BY n;
CREATE TABLE trial_p (i INT AUTO_INCREMENT PRIMARY KEY, id INT, name VARCHAR(100));
INSERT INTO trial_p (id,name) SELECT id,LEFT(name,100) FROM products ORDER BY id LIMIT 50;
SELECT COUNT(*) INTO @p FROM trial_p; SELECT IFNULL(MAX(id),0) INTO @o FROM orders;
SELECT IFNULL(MAX(id),0) INTO @s FROM ship_tos; SELECT IFNULL(MAX(order_number),0) INTO @no FROM orders;
INSERT INTO ship_tos (id,order_id,ship_to_name,first_name,last_name,address_1,city,zip_code,country,phone_number,shipping_method_code,shipping_cost,original_shipping_cost,complete,packages)
 SELECT @s+n,@o+n,'myself','Şükrü',CONCAT('Yılmaz ',n),CONCAT('Atatürk Caddesi ',n),'İzmir','35000','TR','+905320000000','STD',1500,1500,1,'' FROM trial_n;
INSERT INTO order_items (order_id,ship_to_id,product_id,product_name,quantity,price,tax,show_shipped_quantity,shipped_quantity)
 SELECT @o+n,@s+n,p.id,p.name,1+(n+k.d)%3,500+(n*7+k.d*131)%9000,ROUND((500+(n*7+k.d*131)%9000)*0.2),1,IF(n%2,1+(n+k.d)%3,0)
 FROM trial_n JOIN trial_d k ON k.d<3 JOIN trial_p p ON p.i=1+(n+k.d)%@p ORDER BY n,k.d;
INSERT INTO orders (id,billing_first_name,billing_last_name,billing_email_address,billing_company,billing_address_1,billing_city,billing_state,billing_zip_code,billing_country,billing_phone_number,billing_complete,
 subtotal,tax,shipping,total,refunded_amount,order_number,order_date,last_modified_timestamp,contact_id,reference_code,transaction_id,payment_method,currency_code,status,refund_status,refunded_at,http_referer,utm_source,utm_medium,utm_campaign,custom_field_1)
 SELECT @o+n,'Şükrü',CONCAT('Yılmaz ',n),CONCAT('buyer',n%50000,'@example.test'),IF(n%5,'','Örnek Ticaret Ltd. Şti.'),CONCAT('Atatürk Caddesi ',n),'İzmir','Karşıyaka','35000','TR','+905320000000',1,
 t.sub,t.tax,1500,t.sub+t.tax+1500,IF(n%20=0,t.sub,0),@no+n,1798000000-(@orders-n)*400,1798000000-(@orders-n)*400,1+n%300,CONCAT('L',LPAD(CONV(n,10,36),9,'0')),CONCAT('TRX',MD5(n)),
 IF(n%3,'Credit/Debit Card','Offline Payment'),'TRY',ELT(1+n%10,'complete','complete','complete','complete','complete','complete','exported','exported','cancelled','incomplete'),
 IF(n%20=0,'refunded',''),IF(n%20=0,1798000000-(@orders-n)*400+90000,NULL),CONCAT('https://search.example.test/?q=',MD5(CONCAT('q',n))),'newsletter','email',CONCAT('campaign-',n%40),CONCAT('Kapıda bırakın ',n)
 FROM trial_n JOIN (SELECT order_id,SUM(price*quantity) AS sub,SUM(tax*quantity) AS tax FROM order_items WHERE order_id>@o GROUP BY order_id) t ON t.order_id=@o+n;
DROP TABLE trial_d,trial_n,trial_p;
```
