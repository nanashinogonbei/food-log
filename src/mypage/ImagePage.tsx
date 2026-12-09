import { useUser } from '@clerk/clerk-react'
import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { PHOTO_BASE_URL, fetchUserProductPhotos } from '../product/photoRequest.ts'
import type { UserProductPhoto } from '../product/photoRequest.ts'
import { formatJapaneseDate } from '../valuation/format.ts'
import { useBodyId } from '../components/useBodyId.ts'

const STATUS_LABELS: Record<UserProductPhoto['status'], string> = {
  pending: '承認待ち',
  approved: '公開中',
  rejected: '却下',
}

const PAGE_SIZE = 12

/** マイページの商品画像タブ: ログインユーザー自身が投稿した商品画像の一覧を表示する */
function ImagePage() {
  useBodyId('MYPAGE')
  const { userId: publicId } = useParams<{ userId: string }>()
  const { user } = useUser()
  // APIには（URLの公開用IDではなく）ClerkのユーザーIDを渡す
  const userId = user?.id
  const navigate = useNavigate()
  const [photos, setPhotos] = useState<UserProductPhoto[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [visibleCount, setVisibleCount] = useState(PAGE_SIZE)

  useEffect(() => {
    if (!userId) {
      return
    }

    let isMounted = true

    fetchUserProductPhotos(userId)
      .then((data) => {
        if (isMounted) {
          setPhotos(data)
        }
      })
      .catch((err: unknown) => {
        if (isMounted) {
          setError(err instanceof Error ? err.message : '投稿した画像の取得に失敗しました')
        }
      })
      .finally(() => {
        if (isMounted) {
          setIsLoading(false)
        }
      })

    return () => {
      isMounted = false
    }
  }, [userId])

  // 商品ID毎にまとめる（photos は新しい投稿順のため、商品は最新の投稿がある順、商品内の画像も新しい順になる）
  const groups: { productId: number; productName: string; photos: UserProductPhoto[] }[] = []
  for (const photo of photos) {
    const group = groups.find((item) => item.productId === photo.productId)
    if (group) {
      group.photos.push(photo)
    } else {
      groups.push({ productId: photo.productId, productName: photo.productName, photos: [photo] })
    }
  }

  const visibleGroups = groups.slice(0, visibleCount)
  const hasMore = visibleCount < groups.length

  return (
    <div id="l-content">
      <div id="l-breadcrumb">
        <Link to="/">HOME</Link> &gt;{' '}
        <Link to={`/mypage/${publicId}`}>マイページ</Link> &gt;{' '}
        商品画像
      </div>

      <h1 className="heading -typeA">商品画像</h1>
      <button
        type="button"
        className="elem-button -typeA"
        onClick={() => navigate(`/mypage/${publicId}/image/post`)}
      >
        商品画像を投稿する
      </button>

      <section className="product-content">

        <h2 className="heading -typeB">
          投稿した商品画像
          {!isLoading && !error && <span className="count">（{groups.length}商品・全{photos.length}枚）</span>}
        </h2>

        {isLoading && <p className="stack-loading">読み込み中...</p>}
        {error && <p className="stack-error">{error}</p>}
        {!isLoading && !error && photos.length === 0 && <p className="stack-error">まだ商品画像を投稿していません。</p>}

        <ul className="list-image">
          {visibleGroups.map((group) => (
            <li key={group.productId} className="item">
              <p className="name">
                <Link to={`/product/${group.productId}`} className="elem-link -typeA">{group.productName}</Link>
              </p>
              <ul className="stack-photos">
                {group.photos.map((photo) => (
                  <li key={photo.id} className={`photo -${photo.status}`}>
                    <figure>
                      {photo.url ? (
                        <img src={`${PHOTO_BASE_URL}${photo.url}`} alt={group.productName} />
                      ) : (
                        <span className="elem-noImage">却下された画像</span>
                      )}
                    </figure>
                    <p className="date">{formatJapaneseDate(photo.createdAt)} 投稿</p>
                    {photo.status !== 'approved' && <span className="status">{STATUS_LABELS[photo.status]}</span>}
                  </li>
                ))}
              </ul>
            </li>
          ))}
        </ul>

        {hasMore && (
          <div className="stack-button">
            <a
              href="#"
							className="button-more elem-link"
              role="button"
              onClick={(event) => {
                event.preventDefault()
                setVisibleCount((count) => count + PAGE_SIZE)
              }}
            >
              もっと見る
            </a>
          </div>
        )}

      </section>
    </div>
  )
}

export default ImagePage
