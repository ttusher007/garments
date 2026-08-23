-- =============================================================================
-- Wipe daily production + sales orders (so you can re-enter with colors)
-- DB: garments (MySQL)
-- KEEP: buyers, styles, colors, units, stages, LCs, inventory txns, POs, manual journals
-- REMOVE: production_entries, sales_orders(+items), delivery_challans(+items),
--         auto journals posted from challans (source = 'delivery-challan'),
--         commercial invoices that only wrapped those challans
-- =============================================================================

-- 0) Preview counts (run first, optional)
SELECT 'production_entries' AS tbl, COUNT(*) AS n FROM production_entries
UNION ALL SELECT 'sales_orders', COUNT(*) FROM sales_orders
UNION ALL SELECT 'sales_order_items', COUNT(*) FROM sales_order_items
UNION ALL SELECT 'delivery_challans', COUNT(*) FROM delivery_challans
UNION ALL SELECT 'delivery_challan_items', COUNT(*) FROM delivery_challan_items
UNION ALL SELECT 'challan_journals', COUNT(*) FROM journals WHERE source = 'delivery-challan'
UNION ALL SELECT 'commercial_invoices', COUNT(*) FROM commercial_invoices;

START TRANSACTION;

-- 1) Auto accounting vouchers created from delivery challans
--    (journal_entries cascade when journals are deleted)
DELETE FROM journals
WHERE source = 'delivery-challan';

-- 2) Unlink challans from commercial invoices, then remove challan lines + challans
UPDATE delivery_challans SET commercial_invoice_id = NULL;

DELETE FROM delivery_challan_items;
DELETE FROM delivery_challans;

-- 3) Commercial invoices that no longer have any challans
DELETE ci FROM commercial_invoices ci
LEFT JOIN delivery_challans dc ON dc.commercial_invoice_id = ci.id
WHERE dc.id IS NULL;

-- 4) Daily production
DELETE FROM production_entries;

-- 5) Sales orders
--    sales_order_items cascade from sales_orders
--    purchase_orders.sales_order_id / inventory_transactions.sales_order_id → NULL
DELETE FROM sales_order_items;
DELETE FROM sales_orders;

-- 6) Verify (all should be 0 for the wiped tables)
SELECT 'production_entries' AS tbl, COUNT(*) AS n FROM production_entries
UNION ALL SELECT 'sales_orders', COUNT(*) FROM sales_orders
UNION ALL SELECT 'sales_order_items', COUNT(*) FROM sales_order_items
UNION ALL SELECT 'delivery_challans', COUNT(*) FROM delivery_challans
UNION ALL SELECT 'delivery_challan_items', COUNT(*) FROM delivery_challan_items
UNION ALL SELECT 'challan_journals', COUNT(*) FROM journals WHERE source = 'delivery-challan';

-- If counts look right:
COMMIT;
-- If anything looks wrong:
-- ROLLBACK;
