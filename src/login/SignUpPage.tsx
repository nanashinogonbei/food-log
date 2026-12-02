import { SignUp } from '@clerk/clerk-react'
import { useBodyId } from '../components/useBodyId.ts'

// アカウント作成ページ (/signup)
function SignUpPage() {
  useBodyId('SIGN')

  return (
    <div id="l-content">
      <div className="stack-loginForms">
        <SignUp routing="hash" signInUrl="/signin" forceRedirectUrl="/signup-complete" />
      </div>
    </div>
  )
}

export default SignUpPage
