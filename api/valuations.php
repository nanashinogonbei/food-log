<?php

declare(strict_types=1);

require __DIR__ . '/db.php';

// products.php で保存された商品写真の参照先と合わせる
const UPLOAD_URL_BASE = '/uploads/products/';

const SCORE_LABELS = [
    'poor' => 'イマイチ',
    'like' => '好き',
    'love' => '大好き',
    'comment' => 'コメントのみ',
];

const RECENT_VALUATIONS_LIMIT = 5;
const COMMENT_MIN_LENGTH = 10;
const COMMENT_MAX_LENGTH = 2000;
const PURCHASE_PRICE_MAX_LENGTH = 10;
const PURCHASE_STORE_MAX_LENGTH = 50;
const PURCHASE_BRANCH_MAX_LENGTH = 50;
const PURCHASE_URL_MAX_LENGTH = 500;
const PURCHASE_DETAIL_MAX_LENGTH = 100;
const PURCHASE_REGION_MAX_LENGTH = 100;
/** 購入場所の種別 */
const PURCHASE_TYPES = ['store', 'vending', 'online', 'other'];

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    handleListValuations();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    handleDeleteValuation();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * エラーレスポンスを返して処理を終了する。
 */
function respondError(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * GET /api/valuations.php?ranking=weekly|monthly|quarterly[&categoryIds=1,9,39]
 *   期間内（週間=直近7日/月間=直近1ヶ月/四半期=直近3ヶ月）に投稿された評価数の多い順に
 *   商品を最大5件返す（トップページ／中カテゴリーページの「注目の商品」ランキング用）。
 *   categoryIds を付けると、そのカテゴリーに属する商品だけを対象にする。
 * GET /api/valuations.php?publicId=xxx
 *   指定した公開用ID(users.public_id)のユーザーが投稿した評価一覧を返す（誰でも見られるユーザーページ用）。
 *   公開されていない商品（申請中・非公開）の評価は含めない。返り値の userId にはClerkのIDではなく公開用IDを入れる。
 * GET /api/valuations.php?userId=xxx
 *   指定ユーザーが投稿した評価一覧を返す（マイページの商品評価タブ用）。
 * GET /api/valuations.php?productId=1
 *   指定商品に投稿された評価一覧を返す（製品ページ用）。
 * GET /api/valuations.php?recent=1[&categoryIds=1,9,39]
 *   最近投稿された評価を新しい順に最大5件返す（トップページ／中カテゴリーページの「最近追加」の評価タブ用）。
 * ranking, recent, userId+productId はこの優先順位で1つだけ処理する。いずれも未指定の場合は空配列を返す。
 */
function handleListValuations(): void
{
    $ranking = trim((string) ($_GET['ranking'] ?? ''));

    if ($ranking !== '') {
        handleProductRanking($ranking, parseCategoryIdsParam(trim((string) ($_GET['categoryIds'] ?? ''))));
        return;
    }

    if (($_GET['recent'] ?? '') === '1') {
        handleRecentValuations(parseCategoryIdsParam(trim((string) ($_GET['categoryIds'] ?? ''))));
        return;
    }

    $publicId = trim((string) ($_GET['publicId'] ?? ''));

    if ($publicId !== '') {
        handleListValuationsByPublicId($publicId);
        return;
    }

    $userId = trim((string) ($_GET['userId'] ?? ''));
    $productId = trim((string) ($_GET['productId'] ?? ''));

    if ($userId === '' && $productId === '') {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        return;
    }

    if ($productId !== '' && !ctype_digit($productId)) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        return;
    }

    try {
        $pdo = getPdoConnection();

        $conditions = [];
        $params = [];

        if ($userId !== '') {
            // DBにはサイト用のユーザーID(users.id)で保存しているため、ClerkのユーザーIDから変換する
            $siteUserId = findUserIdByClerkId($pdo, $userId);

            if ($siteUserId === null) {
                echo json_encode([], JSON_UNESCAPED_UNICODE);
                return;
            }

            $conditions[] = 'v.user_id = :user_id';
            $params['user_id'] = $siteUserId;
        }

        if ($productId !== '') {
            $conditions[] = 'v.product_id = :product_id';
            $params['product_id'] = $productId;
        }

        $where = implode(' AND ', $conditions);

        $stmt = $pdo->prepare(
            "SELECT v.id, v.product_id, p.name AS product_name, u.public_id AS user_id, u.display_name AS user_display_name, v.score, v.comment,
                    v.purchase_price, v.purchase_region, v.purchase_type, v.purchase_store, v.purchase_branch, v.purchase_url, v.purchase_detail,
                    v.created_at, v.updated_at
             FROM product_valuations v
             INNER JOIN users u ON u.id = v.user_id
             INNER JOIN products p ON p.id = v.product_id
             WHERE $where
             ORDER BY v.created_at DESC"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $result = formatValuationRows($pdo, $rows);

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '評価一覧の取得に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 公開用IDのユーザーが投稿した評価一覧を返す（誰でも見られるユーザーページ用）。
 * ClerkのユーザーIDは返さず、userId には公開用IDを入れる。
 */
function handleListValuationsByPublicId(string $publicId): void
{
    try {
        $pdo = getPdoConnection();

        $stmt = $pdo->prepare(
            "SELECT v.id, v.product_id, p.name AS product_name, u.public_id AS user_id, u.display_name AS user_display_name, v.score, v.comment,
                    v.purchase_price, v.purchase_region, v.purchase_type, v.purchase_store, v.purchase_branch, v.purchase_url, v.purchase_detail,
                    v.created_at, v.updated_at
             FROM product_valuations v
             INNER JOIN users u ON u.id = v.user_id
             INNER JOIN products p ON p.id = v.product_id
             WHERE u.public_id = :public_id
               AND p.status NOT IN ('pending', 'private')
             ORDER BY v.created_at DESC"
        );
        $stmt->execute(['public_id' => $publicId]);

        echo json_encode(formatValuationRows($pdo, $stmt->fetchAll()), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '評価一覧の取得に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * product_valuations と products を結合した行の配列を、フロントに返すJSON形式に整形する
 * （商品の1枚目の写真URLを付与する）。
 *
 * @param list<array<string,mixed>> $rows v.id, v.product_id, product_name, user_id（投稿者の公開用ID）, v.score, v.comment,
 *                                        v.purchase_price, v.purchase_region, v.purchase_type, v.purchase_store, v.purchase_branch, v.purchase_url,
 *                                        v.purchase_detail, v.created_at, v.updated_at を含む行
 * @return list<array<string,mixed>>
 */
function formatValuationRows(PDO $pdo, array $rows): array
{
    $productIds = array_values(array_unique(
        array_map(static fn (array $row): int => (int) $row['product_id'], $rows)
    ));
    $photoByProductId = [];

    if (count($productIds) > 0) {
        $photoPlaceholders = implode(',', array_fill(0, count($productIds), '?'));
        $photoStmt = $pdo->prepare(
            "SELECT product_id, filename FROM product_photos
             WHERE product_id IN ($photoPlaceholders) AND status = 'approved'
             ORDER BY product_id ASC, is_cover DESC, created_at DESC, display_order ASC, id ASC"
        );
        $photoStmt->execute($productIds);

        foreach ($photoStmt->fetchAll() as $photoRow) {
            $pid = (int) $photoRow['product_id'];
            if (!isset($photoByProductId[$pid])) {
                $photoByProductId[$pid] = UPLOAD_URL_BASE . $photoRow['filename'];
            }
        }
    }

    $result = array_map(static function (array $row) use ($photoByProductId): array {
        $pid = (int) $row['product_id'];

        return [
            'id' => (int) $row['id'],
            'productId' => $pid,
            'productName' => $row['product_name'],
            'productPhoto' => $photoByProductId[$pid] ?? null,
            // 投稿者の公開用ID（ClerkのユーザーIDは返さない）
            'userId' => $row['user_id'],
            // 投稿者の表示名（未設定の場合は null）
            'userDisplayName' => $row['user_display_name'] ?? null,
            'score' => $row['score'],
            'scoreLabel' => SCORE_LABELS[$row['score']] ?? $row['score'],
            'comment' => $row['comment'],
            'purchasePrice' => $row['purchase_price'],
            'purchaseRegion' => $row['purchase_region'],
            'purchaseType' => $row['purchase_type'],
            'purchaseStore' => $row['purchase_store'],
            'purchaseBranch' => $row['purchase_branch'],
            'purchaseUrl' => $row['purchase_url'],
            'purchaseDetail' => $row['purchase_detail'],
            'createdAt' => $row['created_at'],
            'updatedAt' => $row['updated_at'],
        ];
    }, $rows);

    return $result;
}

/**
 * 最近投稿された評価を新しい順に最大 RECENT_VALUATIONS_LIMIT 件返す（「最近追加」の評価タブ用）。
 * 承認済み(approved)の商品に対する評価のみを対象とする。
 * $categoryIds が指定された場合は、そのカテゴリーに属する商品への評価に絞り込む。
 *
 * @param list<string> $categoryIds
 */
function handleRecentValuations(array $categoryIds = []): void
{
    try {
        $pdo = getPdoConnection();

        $categoryCondition = count($categoryIds) > 0 ? 'AND ' . buildCategoryFilterSql('p', $categoryIds) : '';

        $stmt = $pdo->prepare(
            "SELECT v.id, v.product_id, p.name AS product_name, u.public_id AS user_id, u.display_name AS user_display_name, v.score, v.comment,
                    v.purchase_price, v.purchase_region, v.purchase_type, v.purchase_store, v.purchase_branch, v.purchase_url, v.purchase_detail,
                    v.created_at, v.updated_at
             FROM product_valuations v
             INNER JOIN users u ON u.id = v.user_id
             INNER JOIN products p ON p.id = v.product_id
             WHERE p.status = 'approved' $categoryCondition
             ORDER BY v.created_at DESC, v.id DESC
             LIMIT " . RECENT_VALUATIONS_LIMIT
        );
        $stmt->execute(count($categoryIds) > 0 ? array_merge($categoryIds, $categoryIds) : []);
        $rows = $stmt->fetchAll();

        echo json_encode(formatValuationRows($pdo, $rows), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '最近の評価の取得に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 期間内に投稿された評価数の多い順に商品を最大5件返す（トップページのランキング用）。
 * period は 'weekly'（直近7日）/ 'monthly'（直近1ヶ月）/ 'quarterly'（直近3ヶ月）のいずれか。
 * 不正な period の場合は空配列を返す。
 * $categoryIds が指定された場合は、そのカテゴリーに属する（承認待ちでない）商品だけを集計対象にする。
 *
 * @param list<string> $categoryIds
 */
function handleProductRanking(string $period, array $categoryIds = []): void
{
    $intervals = [
        'weekly' => '7 DAY',
        'monthly' => '1 MONTH',
        'quarterly' => '3 MONTH',
    ];

    if (!isset($intervals[$period])) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        return;
    }

    try {
        $pdo = getPdoConnection();

        // $intervals はホワイトリストの固定値のみを埋め込むため、SQLインジェクションの心配はない。
        $hasCategoryFilter = count($categoryIds) > 0;
        $categoryJoin = $hasCategoryFilter ? 'INNER JOIN products p ON p.id = v.product_id' : '';
        $categoryCondition = $hasCategoryFilter
            ? "AND p.status NOT IN ('pending', 'private') AND " . buildCategoryFilterSql('p', $categoryIds)
            : '';

        $stmt = $pdo->prepare(
            "SELECT v.product_id, COUNT(*) AS valuation_count
             FROM product_valuations v
             $categoryJoin
             WHERE v.created_at >= NOW() - INTERVAL {$intervals[$period]} $categoryCondition
             GROUP BY v.product_id
             ORDER BY valuation_count DESC, v.product_id ASC
             LIMIT 5"
        );
        $stmt->execute($hasCategoryFilter ? array_merge($categoryIds, $categoryIds) : []);
        $rankingRows = $stmt->fetchAll();

        if (count($rankingRows) === 0) {
            echo json_encode([], JSON_UNESCAPED_UNICODE);
            return;
        }

        $productIds = array_map(static fn (array $row): int => (int) $row['product_id'], $rankingRows);
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));

        $productStmt = $pdo->prepare("SELECT id, name FROM products WHERE id IN ($placeholders) AND status NOT IN ('pending', 'private')");
        $productStmt->execute($productIds);
        $nameByProductId = [];
        foreach ($productStmt->fetchAll() as $row) {
            $nameByProductId[(int) $row['id']] = $row['name'];
        }

        $photoStmt = $pdo->prepare(
            "SELECT product_id, filename FROM product_photos
             WHERE product_id IN ($placeholders) AND status = 'approved'
             ORDER BY product_id ASC, is_cover DESC, created_at DESC, display_order ASC, id ASC"
        );
        $photoStmt->execute($productIds);
        $photoByProductId = [];
        foreach ($photoStmt->fetchAll() as $row) {
            $pid = (int) $row['product_id'];
            if (!isset($photoByProductId[$pid])) {
                $photoByProductId[$pid] = UPLOAD_URL_BASE . $row['filename'];
            }
        }

        $result = [];
        foreach ($rankingRows as $row) {
            $pid = (int) $row['product_id'];

            // 商品が削除済みなどで名前が引けない場合はランキングから除外する
            if (!isset($nameByProductId[$pid])) {
                continue;
            }

            $result[] = [
                'rank' => count($result) + 1,
                'productId' => $pid,
                'productName' => $nameByProductId[$pid],
                'productPhoto' => $photoByProductId[$pid] ?? null,
                'valuationCount' => (int) $row['valuation_count'],
            ];
        }

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => 'ランキングの取得に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * DELETE /api/valuations.php?id=123&userId=xxx
 *   指定IDの評価を削除する（製品ページの「削除」リンク用）。
 * 投稿者本人（userIdが一致する評価）のみ削除できる。
 * DELETEリクエストはクエリ文字列でパラメータを受け取る（他APIのGETと合わせる）。
 */
function handleDeleteValuation(): void
{
    $id = trim((string) ($_GET['id'] ?? ''));
    // TODO: 本来はClerkのセッション(Authorizationヘッダー)をサーバー側で検証すべきだが、
    // このプロジェクトの他API同様、簡易的にクエリから受け取った値をそのまま使用している。
    $userId = trim((string) ($_GET['userId'] ?? ''));

    if ($id === '' || !ctype_digit($id)) {
        respondError(400, '削除する評価を指定してください。');
    }

    if ($userId === '') {
        respondError(400, 'ユーザーIDが取得できませんでした。再度ログインしてください。');
    }

    try {
        $pdo = getPdoConnection();

        $checkStmt = $pdo->prepare('SELECT user_id FROM product_valuations WHERE id = :id');
        $checkStmt->execute(['id' => $id]);
        $row = $checkStmt->fetch();

        if ($row === false) {
            respondError(404, '指定された評価が見つかりません。');
        }

        // DBにはサイト用のユーザーID(users.id)で保存しているため、ClerkのユーザーIDから変換して照合する
        $siteUserId = findUserIdByClerkId($pdo, $userId);

        if ($siteUserId === null || (int) $row['user_id'] !== $siteUserId) {
            respondError(403, 'この評価を削除する権限がありません。');
        }

        $deleteStmt = $pdo->prepare('DELETE FROM product_valuations WHERE id = :id');
        $deleteStmt->execute(['id' => $id]);

        http_response_code(200);
        echo json_encode(['id' => (int) $id], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '評価の削除に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 購入場所の入力値を検証し、種別に応じて保存する値に整える。
 * 種別に関係のない入力欄の値は破棄する（NULLにする）。
 *
 *   store   : 店名（必須）・支店名
 *   vending : 追加入力なし
 *   online  : 店名（必須）・URL（任意。http/https のみ）
 *   other   : 内容（必須）
 *
 * 種別が未指定の場合は、購入場所なしとして全項目をNULLにする。
 *
 * 購入地域（任意）は種別と独立して保存する。
 *
 * @return array{region:?string,type:?string,store:?string,branch:?string,url:?string,detail:?string}
 */
function normalizePurchasePlace(): array
{
    $type = trim((string) ($_POST['purchaseType'] ?? ''));
    $store = trim((string) ($_POST['purchaseStore'] ?? ''));
    $branch = trim((string) ($_POST['purchaseBranch'] ?? ''));
    $url = trim((string) ($_POST['purchaseUrl'] ?? ''));
    $detail = trim((string) ($_POST['purchaseDetail'] ?? ''));
    $region = trim((string) ($_POST['purchaseRegion'] ?? ''));

    $result = ['region' => null, 'type' => null, 'store' => null, 'branch' => null, 'url' => null, 'detail' => null];

    if ($region !== '') {
        if (mb_strlen($region) > PURCHASE_REGION_MAX_LENGTH) {
            respondError(400, sprintf('購入地域は%d文字以内で入力してください。', PURCHASE_REGION_MAX_LENGTH));
        }
        $result['region'] = $region;
    }

    if ($type === '') {
        return $result;
    }

    if (!in_array($type, PURCHASE_TYPES, true)) {
        respondError(400, '購入場所の種別が不正です。');
    }

    $result['type'] = $type;

    if ($type === 'store' || $type === 'online') {
        if ($store === '') {
            respondError(400, '店名を入力してください。');
        }
        if (mb_strlen($store) > PURCHASE_STORE_MAX_LENGTH) {
            respondError(400, sprintf('店名は%d文字以内で入力してください。', PURCHASE_STORE_MAX_LENGTH));
        }
        $result['store'] = $store;
    }

    if ($type === 'store' && $branch !== '') {
        if (mb_strlen($branch) > PURCHASE_BRANCH_MAX_LENGTH) {
            respondError(400, sprintf('支店名は%d文字以内で入力してください。', PURCHASE_BRANCH_MAX_LENGTH));
        }
        $result['branch'] = $branch;
    }

    if ($type === 'online' && $url !== '') {
        // 画面に出すリンクになるため、http/https のURLのみ許可する（javascript: などを防ぐ）
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (
            mb_strlen($url) > PURCHASE_URL_MAX_LENGTH
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || !in_array($scheme, ['http', 'https'], true)
        ) {
            respondError(400, sprintf('URLは%d文字以内の http:// または https:// から始まる形式で入力してください。', PURCHASE_URL_MAX_LENGTH));
        }
        $result['url'] = $url;
    }

    // その他の内容は必須（自販機は追加入力なし）
    if ($type === 'other') {
        if ($detail === '') {
            respondError(400, '購入場所の内容を入力してください。');
        }
        if (mb_strlen($detail) > PURCHASE_DETAIL_MAX_LENGTH) {
            respondError(400, sprintf('購入場所は%d文字以内で入力してください。', PURCHASE_DETAIL_MAX_LENGTH));
        }
        $result['detail'] = $detail;
    }

    return $result;
}

// --- 入力値の検証 ---

$productId = trim((string) ($_POST['productId'] ?? ''));
$score = trim((string) ($_POST['score'] ?? ''));
$comment = trim((string) ($_POST['comment'] ?? ''));
$purchasePrice = trim((string) ($_POST['purchasePrice'] ?? ''));
// TODO: 本来はClerkのセッション(Authorizationヘッダー)をサーバー側で検証すべきだが、
// このプロジェクトの他API同様、簡易的にフォームから受け取った値をそのまま使用している。
$userId = trim((string) ($_POST['userId'] ?? ''));

if ($productId === '' || !ctype_digit($productId)) {
    respondError(400, '評価する商品を選択してください。');
}

if ($userId === '') {
    respondError(400, 'ユーザーIDが取得できませんでした。再度ログインしてください。');
}

if (!array_key_exists($score, SCORE_LABELS)) {
    respondError(400, '評価を選択してください。');
}

// 投稿者のIPアドレス（product_valuations に記録する。修正投稿の場合は最新の投稿元IPで上書きする）
$ipAddress = getClientIpAddress();

$commentLength = mb_strlen($comment);
if ($commentLength < COMMENT_MIN_LENGTH || $commentLength > COMMENT_MAX_LENGTH) {
    respondError(
        400,
        sprintf('コメントは%d文字以上%d文字以内で入力してください。', COMMENT_MIN_LENGTH, COMMENT_MAX_LENGTH)
    );
}

if ($purchasePrice !== '') {
    // 念のためサーバー側でも全角数字を半角に変換してから検証する
    $purchasePrice = mb_convert_kana($purchasePrice, 'n');

    if (!ctype_digit($purchasePrice) || strlen($purchasePrice) > PURCHASE_PRICE_MAX_LENGTH) {
        respondError(400, sprintf('購入金額は%d桁以内の数字で入力してください。', PURCHASE_PRICE_MAX_LENGTH));
    }
}

$purchasePlace = normalizePurchasePlace();

try {
    $pdo = getPdoConnection();

    // ClerkのユーザーIDをサイト用のユーザーID(users.id)に変換する（未登録なら登録する）
    $siteUserId = resolveUserId($pdo, $userId);

    // 通報を受けて投稿が制限されているアカウントは評価を投稿・修正できない
    if (isUserRestricted($pdo, $siteUserId)) {
        respondError(403, REPORT_RESTRICTED_MESSAGE);
    }

    // 商品の存在チェック（DBに登録されている商品のみ評価可能）
    $checkStmt = $pdo->prepare('SELECT id FROM products WHERE id = :id');
    $checkStmt->execute(['id' => $productId]);
    if ($checkStmt->fetch() === false) {
        respondError(400, '指定された商品が存在しません。');
    }

    // 同一ユーザー・同一商品の評価が既に存在するか確認する。
    // 存在する場合は「新規投稿」ではなく「既存の評価内容を修正」として扱い、
    // 同じ商品に対して複数の評価が登録されないようにする。
    $existingStmt = $pdo->prepare(
        'SELECT id FROM product_valuations WHERE product_id = :product_id AND user_id = :user_id'
    );
    $existingStmt->execute([
        'product_id' => $productId,
        'user_id' => $siteUserId,
    ]);
    $existingRow = $existingStmt->fetch();

    $purchasePriceValue = $purchasePrice !== '' ? $purchasePrice : null;

    if ($existingRow !== false) {
        // --- 更新（修正投稿） ---
        $valuationId = (int) $existingRow['id'];
        $action = 'updated';

        $updateStmt = $pdo->prepare(
            'UPDATE product_valuations
             SET score = :score, comment = :comment, purchase_price = :purchase_price,
                 purchase_region = :purchase_region, purchase_type = :purchase_type, purchase_store = :purchase_store, purchase_branch = :purchase_branch,
                 purchase_url = :purchase_url, purchase_detail = :purchase_detail, ip_address = :ip_address, updated_at = NOW()
             WHERE id = :id'
        );
        $updateStmt->execute([
            'score' => $score,
            'comment' => $comment,
            'purchase_price' => $purchasePriceValue,
            'purchase_region' => $purchasePlace['region'],
            'purchase_type' => $purchasePlace['type'],
            'purchase_store' => $purchasePlace['store'],
            'purchase_branch' => $purchasePlace['branch'],
            'purchase_url' => $purchasePlace['url'],
            'purchase_detail' => $purchasePlace['detail'],
            'ip_address' => $ipAddress,
            'id' => $valuationId,
        ]);
    } else {
        // --- 新規登録 ---
        $action = 'created';

        $insertStmt = $pdo->prepare(
            'INSERT INTO product_valuations
                (product_id, user_id, score, comment, purchase_price, purchase_region, purchase_type, purchase_store, purchase_branch,
                 purchase_url, purchase_detail, ip_address, created_at)
             VALUES
                (:product_id, :user_id, :score, :comment, :purchase_price, :purchase_region, :purchase_type, :purchase_store, :purchase_branch,
                 :purchase_url, :purchase_detail, :ip_address, NOW())'
        );

        try {
            $insertStmt->execute([
                'product_id' => $productId,
                'user_id' => $siteUserId,
                'score' => $score,
                'comment' => $comment,
                'purchase_price' => $purchasePriceValue,
                'purchase_region' => $purchasePlace['region'],
                'purchase_type' => $purchasePlace['type'],
            'purchase_store' => $purchasePlace['store'],
            'purchase_branch' => $purchasePlace['branch'],
            'purchase_url' => $purchasePlace['url'],
            'purchase_detail' => $purchasePlace['detail'],
                'ip_address' => $ipAddress,
            ]);
        } catch (PDOException $e) {
            // UNIQUE KEY (product_id, user_id) に抵触した場合（同時投稿などでの競合）は
            // 既存行を更新する処理にフォールバックする。
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            $action = 'updated';

            $raceStmt = $pdo->prepare(
                'SELECT id FROM product_valuations WHERE product_id = :product_id AND user_id = :user_id'
            );
            $raceStmt->execute(['product_id' => $productId, 'user_id' => $siteUserId]);
            $raceRow = $raceStmt->fetch();
            $valuationId = (int) $raceRow['id'];

            $updateStmt = $pdo->prepare(
                'UPDATE product_valuations
                 SET score = :score, comment = :comment, purchase_price = :purchase_price,
                     purchase_region = :purchase_region, purchase_type = :purchase_type, purchase_store = :purchase_store, purchase_branch = :purchase_branch,
                 purchase_url = :purchase_url, purchase_detail = :purchase_detail, ip_address = :ip_address, updated_at = NOW()
                 WHERE id = :id'
            );
            $updateStmt->execute([
                'score' => $score,
                'comment' => $comment,
                'purchase_price' => $purchasePriceValue,
                'purchase_region' => $purchasePlace['region'],
                'purchase_type' => $purchasePlace['type'],
            'purchase_store' => $purchasePlace['store'],
            'purchase_branch' => $purchasePlace['branch'],
            'purchase_url' => $purchasePlace['url'],
            'purchase_detail' => $purchasePlace['detail'],
                'ip_address' => $ipAddress,
                'id' => $valuationId,
            ]);
        }

        if ($action === 'created') {
            $valuationId = (int) $pdo->lastInsertId();
        }
    }

    http_response_code($action === 'created' ? 201 : 200);
    echo json_encode([
        'id' => $valuationId,
        'productId' => (int) $productId,
        'score' => $score,
        'action' => $action,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => '評価の登録に失敗しました。'], JSON_UNESCAPED_UNICODE);
}
