import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { SignedIn, SignedOut, useUser } from '@clerk/clerk-react'
import { useProduct } from './useProducts.ts'
import { useProductValuations } from '../valuation/useValuations.ts'
import { deleteValuation } from '../valuation/data.ts'
import { useReportedValuationIds } from '../report/useReportedValuationIds.ts'
import ValuationReportButton from './ValuationReportButton.tsx'
import { useCategories } from '../category/useCategories.ts'
import { getCategoryPath } from '../category/data.ts'
import { useBodyId } from '../components/useBodyId.ts'
import { formatJapaneseDate } from '../valuation/format.ts'
import { PlaceValue } from '../valuation/PurchasePlace.tsx'
import { useCurrentUserProfile } from '../user/useUserProfile.ts'
import ProductImages from './ProductImages.tsx'
import ProductPhotoRequest from './ProductPhotoRequest.tsx'
type ValuationTab = 'positive' | 'negative' | 'comment'

// 公開以外のステータスの商品（投稿者本人のみ閲覧可）は、商品名の先頭にステータスを付けて表示する
const PRODUCT_STATUS_PREFIXES: Record<string, string> = {
  pending: '【申請中】',
  private: '【非公開】',
}

function ProductPage() {
  useBodyId('PRODUCT')
  const { productId } = useParams<{ productId: string }>()
  const navigate = useNavigate()
  const { user, isLoaded: isUserLoaded } = useUser()
  // 投稿したユーザー本人は、申請中・非公開の商品も閲覧できる（ログイン状態が判明してから取得する）
  const { product, isLoading, error } = useProduct(productId, user?.id, isUserLoaded)
  const { categories } = useCategories()
  // マイページのURLにはClerkのIDではなく公開用IDを使う
  const { profile } = useCurrentUserProfile()
  const {
    valuations,
    isLoading: isValuationsLoading,
    error: valuationsError,
    reload: reloadValuations,
  } = useProductValuations(productId)
  // ログインユーザーが通報済みの評価（「通報済み」表示用）
  const { reportedIds, markReported } = useReportedValuationIds(user?.id)

  // ログインユーザーが既にこの商品を評価済みかどうか（評価済みなら投稿ボタンを隠す）
  // 評価の userId は投稿者の公開用ID（ClerkのIDではない）なので、自分の公開用IDと比較する
  const hasEvaluated = profile ? valuations.some((valuation) => valuation.userId === profile.publicId) : false

  // 「好き・大好き」＝ポジティブ、「イマイチ」＝ネガティブでタブ表示を分ける（デフォルトはポジティブ）
  const [valuationTab, setValuationTab] = useState<ValuationTab>('positive')
  // 「コメントのみ」は好き嫌いを伴わないため、独立したタブにする
  const positiveValuations = valuations.filter((valuation) => valuation.score === 'like' || valuation.score === 'love')
  const negativeValuations = valuations.filter((valuation) => valuation.score === 'poor')
  const commentValuations = valuations.filter((valuation) => valuation.score === 'comment')
  const visibleValuations =
    valuationTab === 'positive' ? positiveValuations : valuationTab === 'negative' ? negativeValuations : commentValuations

  const handleEvaluateClick = () => {
    if (!user || !product || !profile) {
      return
    }
    navigate(`/mypage/${profile.publicId}/valuation/post?productId=${product.id}`)
  }

  const handleEditClick = (productId: number) => {
    if (!profile) {
      return
    }
    navigate(`/mypage/${profile.publicId}/valuation/post?productId=${productId}`)
  }

  const handleDeleteClick = async (valuationId: number) => {
    if (!user) {
      return
    }
    if (!window.confirm('この評価を削除しますか？')) {
      return
    }
    try {
      await deleteValuation(valuationId, user.id)
      reloadValuations()
    } catch (err) {
      alert(err instanceof Error ? err.message : '評価の削除に失敗しました')
    }
  }

	if (isLoading) {
		return (
			<div className="page-load">
				<p className="stack-loading">読み込み中...</p>
			</div>
		)
	}

  if (error) {
    return (
      <div className="page">
        <p>{error}</p>
      </div>
    )
  }

  if (!product) {
    return (
      <div id="l-content">
        <h1 className="heading -typeA">商品が見つかりません</h1>
        <p><Link to="/" className="elem-link -typeA">トップページに戻る</Link></p>
      </div>
    )
  }

  const categoryPaths = [product.category1, product.category2]
    .map((categorySlug) => getCategoryPath(categories, categorySlug))
    .filter((path) => path.length > 0)

  const purchasePrices = valuations
    .map((valuation) => (valuation.purchasePrice ? Number(valuation.purchasePrice) : NaN))
    .filter((price) => Number.isFinite(price))
  const priceRange =
    purchasePrices.length > 0
      ? { min: Math.min(...purchasePrices), max: Math.max(...purchasePrices) }
      : null

  return (
    <div id="l-content">


			<section className="product-info">
				{(product.photoDetails.length > 0 || product.status === 'approved') && (
					<ProductImages
						key={product.id}
						productName={product.name}
						photos={product.photoDetails}
						footer={
							// 画像を投稿できるのは公開中の商品のみ
							product.status === 'approved' ? (
								<>
									<SignedIn>{user && <ProductPhotoRequest productId={product.id} userId={user.id} />}</SignedIn>
									<SignedOut>
										<p className="stack-photoRequest -login"><Link to="/login" className="elem-link">ログイン</Link>すると、この商品の画像を投稿できます。</p>
									</SignedOut>
								</>
							) : null
						}
					/>
				)}

				<div className="cluster-txt">
					<h1 className="heading -typeA">{PRODUCT_STATUS_PREFIXES[product.status] ?? ''}{product.name}</h1>

					{categoryPaths.length > 0 && (
						<div className="stack-catgory" aria-label="カテゴリー">
							{categoryPaths.map((path) => (
								<p className="elem-category" key={path[path.length - 1].slug}>{path.map((category) => category.name).join(' > ')}</p>
							))}
						</div>
					)}

					{product.requester && (
						<p className="elem-requester">
							申請者: <Link to={`/user/${product.requester.userId}`} className="elem-link">{product.requester.userDisplayName || 'ユーザー'}</Link>さん
						</p>
					)}

					{priceRange && (
						<div className="stack-price">
							<h2 className="heading -typeD">価格帯</h2>
							<p className="elem-priceRange">
								{priceRange.min}円～{priceRange.max}円
							</p>
							<p className="elem-notes -typeA">※ユーザの投稿から算出</p>
						</div>
					)}

					<div className="stack-company">
						<div className="cluster-distributor">
							<h2 className="heading -typeD">販売会社</h2>
							<div>{product.distributor}</div>
						</div>
						{product.manufacturing && (
							<div className="cluster-manufacturing">
								<h2 className="heading -typeD">製造会社</h2>
								<div>{product.manufacturing}</div>
							</div>
						)}
					</div>

				</div>
			</section>


		  {!hasEvaluated && (
				<SignedIn>
					<div class="stack-valuation">
						<button type="button" onClick={handleEvaluateClick} className="elem-button -typeA">この製品を評価する</button>
					</div>
				</SignedIn>
		  )}
		  <SignedOut>
				<div class="stack-valuation">
					<p><Link to="/login" className="elem-link">ログイン</Link>すると、この製品を評価できます。</p>
				</div>
		  </SignedOut>


			<section className="product-valuation">

				<h2 className="heading -typeC">みんなの評価</h2>
				{isValuationsLoading && <p className="stack-loading">読み込み中...</p>}
				{valuationsError && <p>{valuationsError}</p>}
				{!isValuationsLoading && (
					<div className="stack-tabs" role="tablist">
						<a
							role="tab"
							tabIndex={0}
							aria-selected={valuationTab === 'positive'}
							className={`item${valuationTab === 'positive' ? ' -active' : ''}`}
							onClick={() => setValuationTab('positive')}
							onKeyDown={(e) => {
								if (e.key === 'Enter' || e.key === ' ') {
									e.preventDefault()
									setValuationTab('positive')
								}
							}}
						>
							ポジティブ評価（{positiveValuations.length}）
						</a>
						<a
							role="tab"
							tabIndex={0}
							aria-selected={valuationTab === 'comment'}
							className={`item${valuationTab === 'comment' ? ' -active' : ''}`}
							onClick={() => setValuationTab('comment')}
							onKeyDown={(e) => {
								if (e.key === 'Enter' || e.key === ' ') {
									e.preventDefault()
									setValuationTab('comment')
								}
							}}
						>
							コメントのみ（{commentValuations.length}）
						</a>
						<a
							role="tab"
							tabIndex={0}
							aria-selected={valuationTab === 'negative'}
							className={`item${valuationTab === 'negative' ? ' -active' : ''}`}
							onClick={() => setValuationTab('negative')}
							onKeyDown={(e) => {
								if (e.key === 'Enter' || e.key === ' ') {
									e.preventDefault()
									setValuationTab('negative')
								}
							}}
						>
							ネガティブ評価（{negativeValuations.length}）
						</a>
					</div>
				)}

				{!isValuationsLoading && valuations.length === 0 && <p className="elem-noneTxt">まだ評価がありません。</p>}
				{!isValuationsLoading && valuations.length > 0 && visibleValuations.length === 0 && ( <p className="elem-noneTxt">該当する評価はまだありません。</p> )}

				<ul className="stack-listValuation">
					{visibleValuations.map((valuation) => (
						<li key={valuation.id} className="item">
							<div className="cluster-content">
								<p className="elem-user">
									<Link to={`/user/${valuation.userId}`} className="elem-link">{valuation.userDisplayName || 'ユーザー'}</Link>さん
								</p>
								<p className="elem-score">{valuation.scoreLabel}</p>
								<p className="elem-comment">{valuation.comment}</p>
								<div className="stack-purchaseInfo">
									<table className="table -typeB">
										<tbody>
											<tr>
												<th>投稿日：</th>
												<td>
													{formatJapaneseDate(valuation.createdAt)}
													{valuation.updatedAt && <><br />（更新日: {formatJapaneseDate(valuation.updatedAt)}）</>}
												</td>
											</tr>
											{valuation.purchasePrice && (
												<tr>
													<th>購入金額：</th>
													<td>{valuation.purchasePrice}円</td>
												</tr>
											)}
											{valuation.purchaseRegion && (
												<tr>
													<th>購入地域：</th>
													<td>{valuation.purchaseRegion}</td>
												</tr>
											)}
											{valuation.purchaseType !== null && (
												<tr>
													<th>購入場所：</th>
													<td><PlaceValue valuation={valuation} /></td>
												</tr>
											)}
										</tbody>
									</table>
								</div>
							</div>
							<div className="cluster-action">
								{user && profile && valuation.userId === profile.publicId && (
									<p className="elem-actions">
										<button
											type="button"
											className="button-edit"
											onClick={() => handleEditClick(valuation.productId)}
										>
										編集
										</button>
										{' '}
										<button
											type="button"
											className="button-delete"
											onClick={() => handleDeleteClick(valuation.id)}
										>
										削除
										</button>
									</p>
								)}
								{user && profile && valuation.userId !== profile.publicId && (
									<p className="elem-actions">
										<ValuationReportButton
											valuationId={valuation.id}
											reporterUserId={user.id}
											isReported={reportedIds.has(valuation.id)}
											onReported={markReported}
										/>
									</p>
								)}
							</div>
						</li>
					))}
				</ul>
			</section>


    </div>
  )
}

export default ProductPage
