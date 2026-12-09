import { Link, useParams } from 'react-router-dom'
import { useCategories } from './useCategories.ts'
import { findMainCategoryByLabel, getDescendantCategories, getMiddleCategories } from './data.ts'
import FeaturedProductsRanking from '../components/FeaturedProductsRanking.tsx'
import RecentItems from '../components/RecentItems.tsx'
import NotFoundPage from '../NotFoundPage.tsx'
import { useBodyId } from '../components/useBodyId.ts'

function CategoryPage() {
  useBodyId('CATEGORY-BIG')
  const { categoryLabel } = useParams<{ categoryLabel: string }>()
  const { categories, isLoading, error } = useCategories()

  if (isLoading) {
		return (
			<div className="page-load">
				<p className="stack-loading">読み込み中...</p>
			</div>
		)
  }

  if (error) {
    return <div className="page">{error}</div>
  }

  const category = findMainCategoryByLabel(categories, categoryLabel)

  if (!category) {
    return <NotFoundPage />
  }

  const middleCategories = getMiddleCategories(categories, category.slug)

  // 大カテゴリー自身と、その配下（中カテゴリー・小カテゴリー・細区分）すべてに属する商品を対象にする
  const categoryIds = [category.slug, ...getDescendantCategories(categories, category.slug).map((c) => c.slug)]

  return (
    <div id="l-content">
      <div id="l-breadcrumb">
        <Link to="/">HOME</Link> &gt;{' '}
        {category.name}
      </div>
      <h1 className="heading -typeA">{category.name}</h1>
      <ul className="stack-linkLink -typeA">
        {middleCategories.map((middleCategory) => (
          <li key={middleCategory.slug} className="item">
            <Link to={`/category/${category.label}/${middleCategory.label}`}>
              {middleCategory.name}
            </Link>
          </li>
        ))}
      </ul>
      {/* key: 別の大カテゴリーへ移動したときに、タブ選択や取得済みの表示をリセットして作り直す */}
      <FeaturedProductsRanking key={`ranking-${category.slug}`} categoryIds={categoryIds} />
      <RecentItems key={`recent-${category.slug}`} categoryIds={categoryIds} />
    </div>
  )
}

export default CategoryPage
