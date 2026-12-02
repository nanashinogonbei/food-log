-- 商品画像のカバー（最優先表示）フラグを追加する
--   is_cover = 1 の画像は、商品ごとに最大1枚。商品の画像一覧で最優先（先頭）に表示される。
--   管理画面 /admin/product で設定・解除する。
ALTER TABLE `product_photos`
  ADD COLUMN `is_cover` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1=カバー画像（最優先表示）' AFTER `display_order`;
