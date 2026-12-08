-- 商品評価に「コメントのみ」(comment) を追加する
--   評価(score)の選択肢: poor=イマイチ / like=好き / love=大好き / comment=コメントのみ
ALTER TABLE `product_valuations`
  MODIFY COLUMN `score` enum('poor','like','love','comment') NOT NULL COMMENT 'poor=イマイチ / like=好き / love=大好き / comment=コメントのみ';

-- 通報時点の評価にも保存されるため、同じ値を追加する
ALTER TABLE `valuation_reports`
  MODIFY COLUMN `valuation_score` enum('poor','like','love','comment') NOT NULL COMMENT '通報時点の評価';
