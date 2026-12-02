import { Link } from 'react-router-dom'
import { SignedIn, SignedOut, UserButton } from '@clerk/clerk-react'
import { useCurrentUserProfile } from '../user/useUserProfile.ts'

function Header() {
  const { profile } = useCurrentUserProfile()

  return (
    <header id="l-header">
      <Link className="logo" to="/"><img src="/assets/img/logo.png" /></Link>
      <nav className="nav-log">
        <SignedOut>
          <Link to="/signup" className="signup">新規会員登録</Link>
					<Link to="/signin" className="signin">ログイン</Link>
        </SignedOut>
        <SignedIn>
					<div className="mypage">
						{profile && <Link to={`/mypage/${profile.publicId}`}>マイページ</Link>}
						<UserButton />
					</div>
        </SignedIn>
      </nav>
    </header>
  )
}

export default Header
