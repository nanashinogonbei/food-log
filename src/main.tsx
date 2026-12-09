import { StrictMode, useEffect, useState } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter, Link, Route, Routes } from 'react-router-dom'
import { ClerkProvider } from '@clerk/clerk-react'
import { jaJP } from '@clerk/localizations'
import './assets/css/common.css'
import Header from './components/Header.tsx'
import Footer from './components/Footer.tsx'
import SignInPage from './login/SignInPage.tsx'
import SignUpPage from './login/SignUpPage.tsx'
import RequireAuth from './components/RequireAuth.tsx'
import RequireAdmin from './components/RequireAdmin.tsx'
import AdminPage from './admin/AdminPage.tsx'
import AdminImagePage from './admin/AdminImagePage.tsx'
import AdminProductApprovalPage from './admin/AdminProductApprovalPage.tsx'
import AdminProductManagePage from './admin/AdminProductManagePage.tsx'
import AdminReportPage from './admin/AdminReportPage.tsx'
import FeaturedProductsRanking from './components/FeaturedProductsRanking.tsx'
import RecentItems from './components/RecentItems.tsx'
import ProductSearchBox from './components/ProductSearchBox.tsx'
import { useBodyId } from './components/useBodyId.ts'
import CategoryListPage from './category/CategoryListPage.tsx'
import CategoryPage from './category/CategoryPage.tsx'
import MiddleCategoryPage from './category/MiddleCategoryPage.tsx'
import SubCategoryPage from './category/SubCategoryPage.tsx'
import { useCategories } from './category/useCategories.ts'
import { getMainCategories, getMiddleCategories } from './category/data.ts'
import ProductPage from './product/ProductPage.tsx'
import { fetchRandomProductPhotos } from './product/data.ts'
import { PHOTO_BASE_URL } from './product/photoRequest.ts'
import MyPage from './mypage/MyPage.tsx'
import RequestPage from './mypage/RequestPage.tsx'
import RequestPostPage from './mypage/RequestPostPage.tsx'
import ImagePage from './mypage/ImagePage.tsx'
import ImagePostPage from './mypage/ImagePostPage.tsx'
import ValuationPage from './mypage/ValuationPage.tsx'
import ValuationPostPage from './mypage/ValuationPostPage.tsx'
import UserPage from './mypage/UserPage.tsx'
import UserValuationPage from './user/UserValuationPage.tsx'
import SignUpCompletePage from './user/SignUpCompletePage.tsx'
import NotFoundPage from './NotFoundPage.tsx'

const BG_IMAGE_COUNT = 4
const DEFAULT_BG_IMAGE = './assets/img/top-kv06_re7.webp'

// トップページ (/)
function TopPage() {
	useBodyId('TOP')
	const { categories, isLoading, error } = useCategories()
	const mainCategories = getMainCategories(categories)
	// .product-fv の背景画像: アップロード済みの商品画像からランダムに取得する（取得できない間・失敗時は既定の画像）
	const [bgPhotos, setBgPhotos] = useState<string[]>([])

	useEffect(() => {
		let isMounted = true
		fetchRandomProductPhotos(BG_IMAGE_COUNT)
			.then((photos) => {
				if (isMounted) {
					setBgPhotos(photos)
				}
			})
			.catch(() => {})
		return () => {
			isMounted = false
		}
	}, [])

	return (
		<>

			<div className="product-fv">
				<ul className="list-bg">
					{Array.from({ length: BG_IMAGE_COUNT }, (_, index) => (
						<li key={index} className="item">
							<img src={bgPhotos.length > 0 ? `${PHOTO_BASE_URL}${bgPhotos[index % bgPhotos.length]}` : DEFAULT_BG_IMAGE} alt="" />
						</li>
					))}
				</ul>
				<ProductSearchBox />
			</div>

			<div className="product-content">
				<section className="product-category">

					{isLoading && <p className="stack-loading">読み込み中...</p>}
					{error && <p>{error}</p>}
					{mainCategories.map((category) => {
						const middleCategories = getMiddleCategories(categories, category.slug)
						return (
							<div key={category.slug} class="stack-category">
								<h2 class="heading">
								  <Link to={`/category/${category.label}`}>{category.name}</Link>
								</h2>
								<ul className="stack-linkLink -typeA">
								  {middleCategories.map((middleCategory) => (
									<li className="item">
										<Link
										  key={middleCategory.slug}
										  to={`/category/${category.label}/${middleCategory.label}`}
										>
										  {middleCategory.name}
										</Link>
									</li>
								  ))}
								</ul>
							</div>
						)
					})}

				</section>

				<aside className="product-subContent">
					<FeaturedProductsRanking />
					<RecentItems />
				</aside>
			</div>

		</>
	)
}

function App() {
  return (
    <>
      <Header />
      <Routes>
        {/* トップページ */}
        <Route path="/" element={<TopPage />} />
        {/* カテゴリー一覧ページ */}
        <Route path="/category" element={<CategoryListPage />} />
        {/* 大カテゴリーページ */}
        <Route path="/category/:categoryLabel" element={<CategoryPage />} />
        {/* 中カテゴリーページ */}
        <Route path="/category/:categoryLabel/:middleCategoryLabel" element={<MiddleCategoryPage />} />
        {/* 小カテゴリーページ */}
        <Route
          path="/category/:categoryLabel/:middleCategoryLabel/:subCategoryLabel"
          element={<SubCategoryPage />}
        />
        {/* 詳細ページ */}
        <Route path="/product/:productId" element={<ProductPage />} />
        {/* 管理者ページ（要管理者権限） */}
        <Route
          path="/admin"
          element={
            <RequireAdmin>
              <AdminPage />
            </RequireAdmin>
          }
        />
        {/* 商品承認 管理ページ（要管理者権限） */}
        <Route
          path="/admin/product-approval"
          element={
            <RequireAdmin>
              <AdminProductApprovalPage />
            </RequireAdmin>
          }
        />
        {/* 商品 管理ページ（要管理者権限） */}
        <Route
          path="/admin/product"
          element={
            <RequireAdmin>
              <AdminProductManagePage />
            </RequireAdmin>
          }
        />
        {/* 商品画像 管理ページ（要管理者権限） */}
        <Route
          path="/admin/image"
          element={
            <RequireAdmin>
              <AdminImagePage />
            </RequireAdmin>
          }
        />
        {/* 通報 管理ページ（要管理者権限） */}
        <Route
          path="/admin/report"
          element={
            <RequireAdmin>
              <AdminReportPage />
            </RequireAdmin>
          }
        />
        {/* アカウント作成直後の遷移先: users に登録して、ユーザー情報 編集ページへ移動する */}
        {/* ログイン */}
        <Route path="/signin" element={<SignInPage />} />
        {/* アカウント作成 */}
        <Route path="/signup" element={<SignUpPage />} />
        <Route path="/signup-complete" element={<SignUpCompletePage />} />
        {/* ユーザーページ（誰でも閲覧可）: そのユーザーの評価一覧 */}
        <Route path="/user/:userId" element={<UserValuationPage />} />
        {/* マイページ（要ログイン）: /mypage/[userID]/*** */}
        <Route
          path="/mypage/:userId"
          element={
            <RequireAuth>
              <MyPage />
            </RequireAuth>
          }
        />
        {/* 商品申請一覧（要ログイン） */}
        <Route
          path="/mypage/:userId/request"
          element={
            <RequireAuth>
              <RequestPage />
            </RequireAuth>
          }
        />
        {/* 商品申請 投稿（要ログイン） */}
        <Route
          path="/mypage/:userId/request/post"
          element={
            <RequireAuth>
              <RequestPostPage />
            </RequireAuth>
          }
        />
        {/* 商品評価一覧（要ログイン） */}
        <Route
          path="/mypage/:userId/valuation"
          element={
            <RequireAuth>
              <ValuationPage />
            </RequireAuth>
          }
        />
        {/* 商品評価 投稿（要ログイン） */}
        <Route
          path="/mypage/:userId/valuation/post"
          element={
            <RequireAuth>
              <ValuationPostPage />
            </RequireAuth>
          }
        />
        {/* 商品画像一覧（要ログイン） */}
        <Route
          path="/mypage/:userId/image"
          element={
            <RequireAuth>
              <ImagePage />
            </RequireAuth>
          }
        />
        {/* 商品画像 投稿（要ログイン） */}
        <Route
          path="/mypage/:userId/image/post"
          element={
            <RequireAuth>
              <ImagePostPage />
            </RequireAuth>
          }
        />
        {/* ユーザー情報 編集（要ログイン） */}
        <Route
          path="/mypage/:userId/user"
          element={
            <RequireAuth>
              <UserPage />
            </RequireAuth>
          }
        />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
      <Footer />
    </>
  )
}

// Import your Publishable Key
const PUBLISHABLE_KEY = import.meta.env.VITE_CLERK_PUBLISHABLE_KEY

if (!PUBLISHABLE_KEY) {
  throw new Error('Add your Clerk Publishable Key to the .env file')
}

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <ClerkProvider publishableKey={PUBLISHABLE_KEY} localization={jaJP}>
      <BrowserRouter>
        <App />
      </BrowserRouter>
    </ClerkProvider>
  </StrictMode>,
)
