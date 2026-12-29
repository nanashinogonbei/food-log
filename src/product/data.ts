// PHP API (api/products.php) へ商品申請を送信する

export interface ProductRequestPayload {
  userId: string
  name: string
  category1: string
  category2?: string
  distributor: string
  manufacturing?: string
  photos: File[]
}

export interface ProductRequestResult {
  id: number
  status: string
  photos: string[]
}

export interface ProductPhotoDetail {
  /** 画像のパス（アップロード先のURLの前に付けて表示する） */
  url: string
  /** 投稿日時 */
  createdAt: string
  /** 投稿者の公開用ID（ユーザーページ /user/[userID] のURLに使う） */
  userId: string
  /** 投稿者の表示名（未設定の場合は null） */
  userDisplayName: string | null
}

export interface ProductRequester {
  /** 申請者の公開用ID（ユーザーページ /user/[userID] のURLに使う） */
  userId: string
  /** 申請者の表示名（未設定の場合は null） */
  userDisplayName: string | null
}

export interface ProductSummary {
  id: number
  name: string
  category1: string | null
  category2: string | null
  distributor: string
  manufacturing: string | null
  status: string
  createdAt: string
  photos: string[]
  /** 商品ページ用の写真一覧（投稿日が新しい順。同じ投稿内は優先順位順） */
  photoDetails: ProductPhotoDetail[]
  /** 商品を申請したユーザー（取得できない場合は null） */
  requester: ProductRequester | null
  /** 商品ごとのコメント数（ポジティブ=好き・大好き / コメントのみ / ネガティブ=イマイチ） */
  valuationCounts: { positive: number; comment: number; negative: number }
}

const API_BASE_URL = import.meta.env.VITE_API_BASE_URL ?? '/api'

/**
 * 指定したカテゴリーID群のいずれかに属する商品一覧をAPI(api/products.php)から取得する。
 * カテゴリーページの「すべて」タブでは、自身のIDと子カテゴリーのIDをまとめて渡す。
 */
export async function fetchProductsByCategoryIds(categoryIds: string[]): Promise<ProductSummary[]> {
  if (categoryIds.length === 0) {
    return []
  }

  const params = new URLSearchParams({ categoryIds: categoryIds.join(',') })

  const response = await fetch(`${API_BASE_URL}/products.php?${params.toString()}`, {
    method: 'GET',
    mode: 'cors',
    cache: 'default',
    credentials: 'include',
  })

  if (!response.ok) {
    throw new Error(`商品一覧の取得に失敗しました (status: ${response.status})`)
  }

  return response.json() as Promise<ProductSummary[]>
}

/**
 * 最近追加された商品を新しい順に最大5件取得する（「最近追加」の商品タブ用）。
 * 承認済みの商品のみが返る。categoryIds を渡すと、そのカテゴリー群に属する商品に絞り込む。
 */
export async function fetchRecentProducts(categoryIds: string[] = []): Promise<ProductSummary[]> {
  const params = new URLSearchParams({ recent: '1' })
  if (categoryIds.length > 0) {
    params.set('categoryIds', categoryIds.join(','))
  }

  const response = await fetch(`${API_BASE_URL}/products.php?${params.toString()}`, {
    method: 'GET',
    mode: 'cors',
    cache: 'default',
    credentials: 'include',
  })

  if (!response.ok) {
    throw new Error(`最近追加された商品の取得に失敗しました (status: ${response.status})`)
  }

  return response.json() as Promise<ProductSummary[]>
}

/**
 * 指定したユーザーが申請した商品一覧を取得する（マイページの商品申請タブ用）。
 */
export async function fetchProductsByUser(userId: string): Promise<ProductSummary[]> {
  const params = new URLSearchParams({ userId })

  const response = await fetch(`${API_BASE_URL}/products.php?${params.toString()}`, {
    method: 'GET',
    mode: 'cors',
    cache: 'default',
    credentials: 'include',
  })

  if (!response.ok) {
    throw new Error(`商品一覧の取得に失敗しました (status: ${response.status})`)
  }

  return response.json() as Promise<ProductSummary[]>
}

export interface SearchProductsOptions {
  /** true の場合、承認待ち(pending)の商品を除外する（トップページの商品名検索用） */
  publicOnly?: boolean
}

/**
 * 商品名の部分一致で商品を検索する（商品評価ページ／トップページのオートコンプリート用）。
 */
export async function searchProductsByName(
  name: string,
  options: SearchProductsOptions = {},
): Promise<ProductSummary[]> {
  const trimmed = name.trim()

  if (trimmed === '') {
    return []
  }

  const params = new URLSearchParams({ name: trimmed })
  if (options.publicOnly) {
    params.set('publicOnly', '1')
  }

  const response = await fetch(`${API_BASE_URL}/products.php?${params.toString()}`, {
    method: 'GET',
    mode: 'cors',
    cache: 'default',
    credentials: 'include',
  })

  if (!response.ok) {
    throw new Error(`商品の検索に失敗しました (status: ${response.status})`)
  }

  return response.json() as Promise<ProductSummary[]>
}

/**
 * 指定したIDの商品を1件取得する（製品ページ、商品評価ページの事前選択用）。
 * 存在しない場合は null を返す。
 *
 * userId を指定すると、その商品の申請者本人である場合に限り、
 * pending（承認待ち）の商品も取得できる（商品申請直後の事前選択用）。
 */
export async function fetchProductById(id: string, userId?: string): Promise<ProductSummary | null> {
  if (id.trim() === '') {
    return null
  }

  const params = new URLSearchParams({ id })
  if (userId) {
    params.set('userId', userId)
  }

  const response = await fetch(`${API_BASE_URL}/products.php?${params.toString()}`, {
    method: 'GET',
    mode: 'cors',
    cache: 'default',
    credentials: 'include',
  })

  if (!response.ok) {
    throw new Error(`商品の取得に失敗しました (status: ${response.status})`)
  }

  return response.json() as Promise<ProductSummary | null>
}

/**
 * 商品申請フォームの内容をAPI(api/products.php)に送信する。
 * 商品写真は複数枚まとめて multipart/form-data で送る。
 */
export async function submitProductRequest(payload: ProductRequestPayload): Promise<ProductRequestResult> {
  const formData = new FormData()
  formData.append('userId', payload.userId)
  formData.append('name', payload.name)
  formData.append('category1', payload.category1)
  if (payload.category2) {
    formData.append('category2', payload.category2)
  }
  formData.append('distributor', payload.distributor)
  if (payload.manufacturing) {
    formData.append('manufacturing', payload.manufacturing)
  }
  payload.photos.forEach((photo) => {
    formData.append('photo[]', photo)
  })

  const response = await fetch(`${API_BASE_URL}/products.php`, {
    method: 'POST',
    mode: 'cors',
    credentials: 'include',
    body: formData,
  })

  const data: unknown = await response.json().catch(() => null)

  if (!response.ok) {
    const message =
      data && typeof data === 'object' && 'error' in data
        ? String((data as { error: unknown }).error)
        : `商品申請に失敗しました (status: ${response.status})`
    throw new Error(message)
  }

  return data as ProductRequestResult
}

/**
 * 公開中の商品の画像URL（/uploads/products/...）をランダムに取得する（トップページの背景画像用）。
 */
export async function fetchRandomProductPhotos(limit = 4): Promise<string[]> {
  const params = new URLSearchParams({ randomPhotos: '1', limit: String(limit) })
  const response = await fetch(`${API_BASE_URL}/products.php?${params.toString()}`, {
    mode: 'cors',
    credentials: 'include',
  })

  if (!response.ok) {
    throw new Error(`画像の取得に失敗しました (status: ${response.status})`)
  }

  return (await response.json()) as string[]
}
