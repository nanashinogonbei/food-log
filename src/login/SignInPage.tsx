import { Navigate } from 'react-router-dom'
import { SignedIn, SignedOut, SignIn } from '@clerk/clerk-react'
import { useBodyId } from '../components/useBodyId.ts'

function SignInPage() {
  useBodyId('SIGN')

  return (
    <div id="l-content">
      <SignedOut>
        <div className="stack-loginForms">
          <SignIn routing="hash" signUpUrl="/signup" />
        </div>
      </SignedOut>
      <SignedIn>
        <Navigate to="/" replace />
      </SignedIn>
    </div>
  )
}

export default SignInPage
