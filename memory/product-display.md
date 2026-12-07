---
name: Product display on home and categories
description: Templates auto.home and auto.category now display products using Fenom + SQL JOIN between modx_site_content and modx_ms2_products
type: project
---

**Rule:** Products in miniShop2 are stored as `modResource` with `class_key='msProduct'`. Product data (price, old_price, article) is in `modx_ms2_products` table, joined on `modx_site_content.id = modx_ms2_products.id` (NOT `product_id`).

**Why:** The `modx_ms2_products` table uses `id` as the primary key that matches `modx_site_content.id`, not `product_id`. Using `product_id` in JOIN causes query failure.

**How to apply:**
- When querying products via raw SQL, always JOIN: `FROM modx_site_content sc INNER JOIN modx_ms2_products p ON sc.id = p.id`
- Templates `auto.home` (ID 2) and `auto.category` (ID 3) use this pattern via Fenom `{set $rows = $_modx->query($sql)}`
- Fields in `modx_ms2_products`: `id, article, price, old_price, weight, remains, reserved, image, thumb, vendor, made_in, new, popular, favorite, tags, color, size, source`
- Categories are `modResource` with `class_key='msCategory'`, stored directly in `modx_site_content`
