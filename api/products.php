<?php

declare(strict_types=1);

require __DIR__ . '/db.php';

// アップロードした写真の保存先。公開Webサーバーから /uploads/products/... で
// 参照できるディレクトリを想定（実運用時はサーバー構成に合わせて調整してください）。
const UPLOAD_DIR = __DIR__ . '/../uploads/products/';
const UPLOAD_URL_BASE = '/uploads/products/';
const MAX_PHOTO_SIZE = 5 * 1024 * 1024; // 5MB
const ALLOWED_MIME_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];
const NAME_SEARCH_LIMIT = 20;
const RECENT_PRODUCTS_LIMIT = 5;

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    handleListProducts();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * GET /api/products.php?id=1
 *   指定した商品を1件取得する（製品ページ、商品評価ページの事前選択用）。
 *   userId も併せて指定された場合、その商品の申請者（requested_by）本人であれば
 *   pending（承認待ち）の商品も取得できる。
 * GET /api/products.php?name=xxx[&publicOnly=1]
 *   商品名の部分一致で検索する（商品評価ページ／トップページのオートコンプリート用）。
 *   publicOnly=1 を付けると承認待ち(pending)の商品を除外する（トップページ用）。
 * GET /api/products.php?userId=xxx
 *   指定したユーザーが申請した商品一覧を返す（マイページの商品申請タブ用）。
 * GET /api/products.php?categoryIds=1,9,39
 *   指定したカテゴリーID群のいずれかに category1 または category2 が一致する商品一覧を返す。
 *   (カテゴリーページで「すべて」タブ＝親＋子カテゴリー群のIDをまとめて渡す使い方を想定)
 * GET /api/products.php?recent=1[&categoryIds=1,9,39]
 *   最近追加された（承認済みの）商品を新しい順に最大5件返す（トップページ／中カテゴリーページの「最近追加」の商品タブ用）。
 *   categoryIds を付けると、そのカテゴリーに属する商品だけに絞り込む。
 * GET /api/products.php?randomPhotos=1[&limit=4]
 *   公開中の商品の画像URLをランダムに返す（トップページの背景画像用）。limit は1〜12（既定4）。
 * id, name, userId, recent, categoryIds はこの優先順位で1つだけ処理する。いずれも未指定の場合は空を返す。
 * ただし id 指定時は userId を同時に指定してもよい（上記の pending 取得の判定に使う）。
 */
function handleListProducts(): void
{
    $id = trim((string) ($_GET['id'] ?? ''));
    $name = trim((string) ($_GET['name'] ?? ''));
    $userId = trim((string) ($_GET['userId'] ?? ''));

    if (($_GET['randomPhotos'] ?? '') === '1') {
        handleRandomPhotos((int) ($_GET['limit'] ?? 4));
        return;
    }

    if ($id !== '') {
        handleGetProductById($id, $userId);
        return;
    }

    if ($name !== '') {
        // publicOnly=1 の場合は承認待ち(pending)を除外する（トップページの商品名検索用）
        $publicOnly = ($_GET['publicOnly'] ?? '') === '1';
        handleSearchProductsByName($name, $publicOnly);
        return;
    }

    if ($userId !== '') {
        handleListProductsByUser($userId);
        return;
    }

    if (($_GET['recent'] ?? '') === '1') {
        handleListRecentProducts();
        return;
    }

    $categoryIdsParam = trim((string) ($_GET['categoryIds'] ?? ''));

    if ($categoryIdsParam === '') {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        return;
    }

    $categoryIds = array_values(array_unique(array_filter(
        array_map('trim', explode(',', $categoryIdsParam)),
        static fn (string $id): bool => ctype_digit($id)
    )));

    if (count($categoryIds) === 0) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        return;
    }

    try {
        $pdo = getPdoConnection();

        $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));

        $stmt = $pdo->prepare(
            "SELECT id, name, category1, category2, distributor, manufacturing, status, created_at
             FROM products
             WHERE (category1 IN ($placeholders) OR category2 IN ($placeholders))
               AND status NOT IN ('pending', 'private')
             ORDER BY created_at DESC"
        );
        $stmt->execute(array_merge($categoryIds, $categoryIds));
        $products = $stmt->fetchAll();

        echo json_encode(attachPhotosAndFormat($pdo, $products), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '商品一覧の取得に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 公開中(approved)の商品の、承認済みの画像URLをランダムに返す（トップページの背景画像用）。
 */
function handleRandomPhotos(int $limit): void
{
    $limit = min(max($limit, 1), 12);

    try {
        $pdo = getPdoConnection();
        $stmt = $pdo->query(
            "SELECT ph.filename
             FROM product_photos ph
             INNER JOIN products pr ON pr.id = ph.product_id
             WHERE ph.status = 'approved' AND pr.status = 'approved'
             ORDER BY RAND()
             LIMIT $limit"
        );

        echo json_encode(
            array_map(static fn (array $row): string => UPLOAD_URL_BASE . $row['filename'], $stmt->fetchAll()),
            JSON_UNESCAPED_UNICODE
        );
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '画像の取得に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 指定したIDの商品を1件取得する。
 * 存在しない場合は null を返す（フロント側で「見つからない」を判定できるように、
 * 一覧系のエンドポイントとは異なり空配列ではなく null を返す）。
 *
 * 通常は status='pending'（承認待ち）の商品を除外するが、
 * $userId が指定され、かつその商品の申請者（requested_by）自身である場合は、
 * pending でも取得できる（商品申請後に自分の申請商品を商品評価ページで
 * 選択済み状態にするための仕様）。
 */
function handleGetProductById(string $id, string $userId): void
{
    if (!ctype_digit($id)) {
        echo json_encode(null, JSON_UNESCAPED_UNICODE);
        return;
    }

    try {
        $pdo = getPdoConnection();

        // DBにはサイト用のユーザーID(users.id)で保存しているため、ClerkのユーザーIDから変換する
        $siteUserId = $userId !== '' ? findUserIdByClerkId($pdo, $userId) : null;

        if ($siteUserId !== null) {
            $stmt = $pdo->prepare(
                "SELECT id, name, category1, category2, distributor, manufacturing, status, created_at
                 FROM products
                 WHERE id = :id AND (status NOT IN ('pending', 'private') OR requested_by = :requested_by)"
            );
            $stmt->execute(['id' => $id, 'requested_by' => $siteUserId]);
        } else {
            $stmt = $pdo->prepare(
                "SELECT id, name, category1, category2, distributor, manufacturing, status, created_at
                 FROM products
                 WHERE id = :id AND status NOT IN ('pending', 'private')"
            );
            $stmt->execute(['id' => $id]);
        }

        $product = $stmt->fetch();

        if ($product === false) {
            echo json_encode(null, JSON_UNESCAPED_UNICODE);
            return;
        }

        $result = attachPhotosAndFormat($pdo, [$product]);
        echo json_encode($result[0], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '商品の取得に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 最近追加された商品を新しい順に最大 RECENT_PRODUCTS_LIMIT 件取得する（トップページの「新着」タブ用）。
 * 承認済み(approved)の商品のみを対象とし、承認待ち・却下の商品は含めない。
 */
function handleListRecentProducts(): void
{
    $categoryIds = parseCategoryIdsParam(trim((string) ($_GET['categoryIds'] ?? '')));

    try {
        $pdo = getPdoConnection();

        $categoryCondition = count($categoryIds) > 0 ? 'AND ' . buildCategoryFilterSql('products', $categoryIds) : '';

        $stmt = $pdo->prepare(
            "SELECT id, name, category1, category2, distributor, manufacturing, status, created_at
             FROM products
             WHERE status = 'approved' $categoryCondition
             ORDER BY created_at DESC, id DESC
             LIMIT " . RECENT_PRODUCTS_LIMIT
        );
        $stmt->execute(count($categoryIds) > 0 ? array_merge($categoryIds, $categoryIds) : []);
        $products = $stmt->fetchAll();

        echo json_encode(attachPhotosAndFormat($pdo, $products), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '最近追加された商品の取得に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 指定したユーザーが申請した商品一覧を取得する（マイページの商品申請タブ用）。
 */
function handleListProductsByUser(string $userId): void
{
    try {
        $pdo = getPdoConnection();

        // DBにはサイト用のユーザーID(users.id)で保存しているため、ClerkのユーザーIDから変換する
        $siteUserId = findUserIdByClerkId($pdo, $userId);

        if ($siteUserId === null) {
            echo json_encode([], JSON_UNESCAPED_UNICODE);
            return;
        }

        $stmt = $pdo->prepare(
            'SELECT id, name, category1, category2, distributor, manufacturing, status, created_at
             FROM products
             WHERE requested_by = :requested_by
             ORDER BY created_at DESC'
        );
        $stmt->execute(['requested_by' => $siteUserId]);
        $products = $stmt->fetchAll();

        echo json_encode(attachPhotosAndFormat($pdo, $products), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '商品一覧の取得に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 商品名の部分一致で商品を検索する。
 * 呼び出し側(フロント)は3文字以上で呼び出す想定だが、サーバー側では簡易な下限のみ課す。
 *
 * 注意: $publicOnly が false（既定）の場合のみ、status='pending'（承認待ち）の商品も含めて返す。
 * $publicOnly が true の場合は pending を除外する（トップページの商品名検索用）。
 * 商品評価 投稿ページ(/mypage/[userID]/valuation/post)のオートコンプリートでは、
 * 承認待ちの商品も「（保留中）」を付けて選択できる仕様のため。
 * それ以外の一覧・取得系エンドポイントでは pending の商品は除外している。
 */
function handleSearchProductsByName(string $name, bool $publicOnly = false): void
{
    try {
        $pdo = getPdoConnection();

        // 非公開(private)の商品は常に除外する。公開用($publicOnly)ではさらに承認待ち(pending)も除外する。
        $statusCondition = $publicOnly ? "AND status NOT IN ('pending', 'private')" : "AND status != 'private'";

        $stmt = $pdo->prepare(
            "SELECT id, name, category1, category2, distributor, manufacturing, status, created_at
             FROM products
             WHERE name LIKE :name $statusCondition
             ORDER BY name ASC
             LIMIT " . NAME_SEARCH_LIMIT
        );
        $stmt->execute(['name' => '%' . $name . '%']);
        $products = $stmt->fetchAll();

        echo json_encode(attachPhotosAndFormat($pdo, $products), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => '商品の検索に失敗しました。'], JSON_UNESCAPED_UNICODE);
    }
}

/**
 * 商品レコードの配列に写真URLを付与し、フロントに返すJSON形式に整形する。
 *
 * @param list<array{id:int|string,name:string,category1:int|string|null,category2:int|string|null,distributor:string,manufacturing:string|null,status:string,created_at:string}> $products
 * @return list<array{id:int,name:string,category1:?string,category2:?string,distributor:string,manufacturing:?string,status:string,createdAt:string,photos:list<string>,photoDetails:list<array{url:string,createdAt:string,userId:string,userDisplayName:?string}>,requester:?array{userId:string,userDisplayName:?string},valuationCounts:array{positive:int,comment:int,negative:int}}>
 */
function attachPhotosAndFormat(PDO $pdo, array $products): array
{
    $productIds = array_map(static fn (array $row): int => (int) $row['id'], $products);
    $photosByProductId = [];

    if (count($productIds) > 0) {
        $photoPlaceholders = implode(',', array_fill(0, count($productIds), '?'));
        $photoStmt = $pdo->prepare(
            "SELECT id, product_id, filename, created_at FROM product_photos
             WHERE product_id IN ($photoPlaceholders) AND status = 'approved'
             ORDER BY product_id ASC, is_cover DESC, created_at DESC, display_order ASC, id ASC"
        );
        $photoStmt->execute($productIds);

        foreach ($photoStmt->fetchAll() as $photoRow) {
            $productId = (int) $photoRow['product_id'];
            $photosByProductId[$productId] ??= [];
            $photosByProductId[$productId][] = UPLOAD_URL_BASE . $photoRow['filename'];
        }
    }

    // 商品ページ用の写真一覧（投稿日が新しい順、同じ投稿内は優先順位(display_order)順。投稿日と投稿者の表示名も付ける）
    // 承認済み(approved)の画像のみ。投稿者は product_photos.requested_by（商品申請時の画像は商品の申請者）
    $photoDetailsByProductId = [];

    if (count($productIds) > 0) {
        $detailStmt = $pdo->prepare(
            "SELECT ph.product_id, ph.filename, ph.created_at, u.public_id AS user_public_id, u.display_name AS user_display_name
             FROM product_photos ph
             INNER JOIN users u ON u.id = ph.requested_by
             WHERE ph.product_id IN ($photoPlaceholders) AND ph.status = 'approved'
             ORDER BY ph.product_id ASC, ph.is_cover DESC, ph.created_at DESC, ph.display_order ASC, ph.id ASC"
        );
        $detailStmt->execute($productIds);

        foreach ($detailStmt->fetchAll() as $detailRow) {
            $photoDetailsByProductId[(int) $detailRow['product_id']][] = [
                'url' => UPLOAD_URL_BASE . $detailRow['filename'],
                'createdAt' => $detailRow['created_at'],
                // ユーザーページ (/user/[userID]) へのリンク用の公開ID
                'userId' => $detailRow['user_public_id'],
                'userDisplayName' => $detailRow['user_display_name'],
            ];
        }
    }

    // 商品の申請ユーザー（商品ページのh1の下に、ユーザーページへのリンク付きで表示する）
    $requesterByProductId = [];

    if (count($productIds) > 0) {
        $requesterStmt = $pdo->prepare(
            "SELECT pr.id AS product_id, u.public_id AS user_public_id, u.display_name AS user_display_name
             FROM products pr
             INNER JOIN users u ON u.id = pr.requested_by
             WHERE pr.id IN ($photoPlaceholders)"
        );
        $requesterStmt->execute($productIds);

        foreach ($requesterStmt->fetchAll() as $requesterRow) {
            $requesterByProductId[(int) $requesterRow['product_id']] = [
                'userId' => $requesterRow['user_public_id'],
                'userDisplayName' => $requesterRow['user_display_name'],
            ];
        }
    }

    // 商品ごとのコメント（評価）数。ポジティブ=好き・大好き / コメントのみ / ネガティブ=イマイチ
    $valuationCountsByProductId = [];

    if (count($productIds) > 0) {
        $countStmt = $pdo->prepare(
            "SELECT product_id, score, COUNT(*) AS valuation_count
             FROM product_valuations
             WHERE product_id IN ($photoPlaceholders)
             GROUP BY product_id, score"
        );
        $countStmt->execute($productIds);

        foreach ($countStmt->fetchAll() as $countRow) {
            $countKey = match ($countRow['score']) {
                'like', 'love' => 'positive',
                'comment' => 'comment',
                default => 'negative',
            };
            $valuationCountsByProductId[(int) $countRow['product_id']][$countKey] =
                ($valuationCountsByProductId[(int) $countRow['product_id']][$countKey] ?? 0) + (int) $countRow['valuation_count'];
        }
    }

    return array_map(static function (array $row) use ($photosByProductId, $photoDetailsByProductId, $requesterByProductId, $valuationCountsByProductId): array {
        $productId = (int) $row['id'];

        return [
            'id' => $productId,
            'name' => $row['name'],
            'category1' => $row['category1'] !== null ? (string) $row['category1'] : null,
            'category2' => $row['category2'] !== null ? (string) $row['category2'] : null,
            'distributor' => $row['distributor'],
            'manufacturing' => $row['manufacturing'],
            'status' => $row['status'],
            'createdAt' => $row['created_at'],
            'photos' => $photosByProductId[$productId] ?? [],
            'photoDetails' => $photoDetailsByProductId[$productId] ?? [],
            'requester' => $requesterByProductId[$productId] ?? null,
            'valuationCounts' => [
                'positive' => $valuationCountsByProductId[$productId]['positive'] ?? 0,
                'comment' => $valuationCountsByProductId[$productId]['comment'] ?? 0,
                'negative' => $valuationCountsByProductId[$productId]['negative'] ?? 0,
            ],
        ];
    }, $products);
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

// --- 入力値の検証 ---

$name = trim((string) ($_POST['name'] ?? ''));
$category1 = trim((string) ($_POST['category1'] ?? ''));
$category2 = trim((string) ($_POST['category2'] ?? ''));
$distributor = trim((string) ($_POST['distributor'] ?? ''));
$manufacturing = trim((string) ($_POST['manufacturing'] ?? ''));
// TODO: 本来はClerkのセッション(Authorizationヘッダー)をサーバー側で検証すべきだが、
// このプロジェクトの他API同様、簡易的にフォームから受け取った値をそのまま使用している。
$userId = trim((string) ($_POST['userId'] ?? ''));

if ($name === '') {
    respondError(400, '商品名を入力してください。');
}

if ($category1 === '' || !ctype_digit($category1)) {
    respondError(400, 'カテゴリー1を選択してください。');
}

if ($category2 !== '' && !ctype_digit($category2)) {
    respondError(400, 'カテゴリー2の指定が不正です。');
}

if ($distributor === '') {
    respondError(400, '販売会社を入力してください。');
}

if ($userId === '') {
    respondError(400, 'ユーザーIDが取得できませんでした。再度ログインしてください。');
}

// 投稿者のIPアドレス（products / product_photos に記録する）
$ipAddress = getClientIpAddress();

// --- 商品写真の検証 (input name="photo[]" で複数送信される想定) ---

$photoFiles = $_FILES['photo'] ?? null;

if (!is_array($photoFiles) || !is_array($photoFiles['name'] ?? null)) {
    respondError(400, '商品写真を1枚以上アップロードしてください。');
}

$photoCount = count($photoFiles['name']);
$validatedPhotos = [];

for ($i = 0; $i < $photoCount; $i++) {
    $error = $photoFiles['error'][$i];

    if ($error === UPLOAD_ERR_NO_FILE) {
        continue;
    }

    if ($error !== UPLOAD_ERR_OK) {
        respondError(400, '商品写真のアップロードに失敗しました。');
    }

    $tmpName = $photoFiles['tmp_name'][$i];
    $size = (int) $photoFiles['size'][$i];

    if (!is_uploaded_file($tmpName)) {
        respondError(400, '商品写真のアップロードに失敗しました。');
    }

    if ($size > MAX_PHOTO_SIZE) {
        respondError(400, '商品写真は1枚あたり5MBまでアップロードできます。');
    }

    $mimeType = (string) (mime_content_type($tmpName) ?: '');

    if (!isset(ALLOWED_MIME_TYPES[$mimeType])) {
        respondError(400, '商品写真はJPEG・PNG・WebP形式のみアップロードできます。');
    }

    $validatedPhotos[] = [
        'tmp_name' => $tmpName,
        'extension' => ALLOWED_MIME_TYPES[$mimeType],
    ];
}

if (count($validatedPhotos) === 0) {
    respondError(400, '商品写真を1枚以上アップロードしてください。');
}

$pdo = null;

try {
    $pdo = getPdoConnection();

    // ClerkのユーザーIDをサイト用のユーザーID(users.id)に変換する（未登録なら登録する）
    $siteUserId = resolveUserId($pdo, $userId);

    // 通報を受けて投稿が制限されているアカウントは商品申請できない
    if (isUserRestricted($pdo, $siteUserId)) {
        respondError(403, REPORT_RESTRICTED_MESSAGE);
    }

    // 同じ商品名がすでに登録（申請中・非公開を含む）されている場合は申請できない
    $duplicateStmt = $pdo->prepare('SELECT id FROM products WHERE name = :name LIMIT 1');
    $duplicateStmt->execute(['name' => $name]);

    if ($duplicateStmt->fetch() !== false) {
        respondError(409, '同じ商品名の商品がすでに登録されています。');
    }

    // カテゴリーの存在チェック
    $checkStmt = $pdo->prepare('SELECT id FROM categories WHERE id = :id');

    $checkStmt->execute(['id' => $category1]);
    if ($checkStmt->fetch() === false) {
        respondError(400, '指定されたカテゴリー1が存在しません。');
    }

    if ($category2 !== '') {
        $checkStmt->execute(['id' => $category2]);
        if ($checkStmt->fetch() === false) {
            respondError(400, '指定されたカテゴリー2が存在しません。');
        }
    }

    $pdo->beginTransaction();

    $insertStmt = $pdo->prepare(
        'INSERT INTO products (name, category1, category2, distributor, manufacturing, requested_by, ip_address, status, created_at)
         VALUES (:name, :category1, :category2, :distributor, :manufacturing, :requested_by, :ip_address, :status, NOW())'
    );

    $insertStmt->execute([
        'name' => $name,
        'category1' => $category1,
        'category2' => $category2 !== '' ? $category2 : null,
        'distributor' => $distributor,
        'manufacturing' => $manufacturing !== '' ? $manufacturing : null,
        'requested_by' => $siteUserId,
        'ip_address' => $ipAddress,
        'status' => 'pending',
    ]);

    $productId = (int) $pdo->lastInsertId();

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
        throw new RuntimeException('アップロード先ディレクトリを作成できませんでした。');
    }

    // 同じ申請の写真は同じ投稿日時にそろえる（商品ページで投稿日の新しい順に並べるときの並びを安定させる）
    $postedTimestamp = time();
    $postedAt = date('Y-m-d H:i:s', $postedTimestamp);

    $photoStmt = $pdo->prepare(
        "INSERT INTO product_photos (product_id, requested_by, filename, display_order, ip_address, status, created_at)
         VALUES (:product_id, :requested_by, :filename, :display_order, :ip_address, 'approved', :created_at)"
    );

    $savedPhotoUrls = [];

    foreach ($validatedPhotos as $index => $photo) {
        $filename = buildProductPhotoFilename($productId, $postedTimestamp, $index + 1, $photo['extension'], UPLOAD_DIR);
        $destination = UPLOAD_DIR . $filename;

        if (!move_uploaded_file($photo['tmp_name'], $destination)) {
            throw new RuntimeException('商品写真の保存に失敗しました。');
        }

        $photoStmt->execute([
            'product_id' => $productId,
            'requested_by' => $siteUserId,
            'filename' => $filename,
            'display_order' => $index,
            'ip_address' => $ipAddress,
            'created_at' => $postedAt,
        ]);

        $savedPhotoUrls[] = UPLOAD_URL_BASE . $filename;
    }

    $pdo->commit();

    http_response_code(201);
    echo json_encode([
        'id' => $productId,
        'status' => 'pending',
        'photos' => $savedPhotoUrls,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    echo json_encode(['error' => '商品の登録に失敗しました。'], JSON_UNESCAPED_UNICODE);
}
