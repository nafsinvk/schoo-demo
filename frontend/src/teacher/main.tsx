import { StrictMode, useState } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter, Routes, Route, Navigate, useNavigate } from 'react-router-dom'
import { tokens, auth, apiBlob } from './api'
import { setPhotoFetcher } from '../components/Avatar'
import SignIn from './SignIn'
import Classes from './Classes'
import Register from './Register'
import Followups from './Followups'
import Fees from './Fees'
import Roster from './Roster'
import Student from './Student'
import AddStudent from './AddStudent'
import Promote from './Promote'
import Records from './Records'
// The design tokens, bundled rather than linked.
//
// They used to be a plain <link> to /css/tokens.css while the app's own CSS was
// content-hashed. The host serves that file with a seven-day cache, so a returning
// browser paired brand-new component CSS with a week-old token file: any token added
// since their last visit resolved to nothing, and the rules using it silently did
// nothing. Bundling makes the two travel together under one hash.
import '../../../css/tokens.css'
import '../app.css'
import './teacher.css'

function Shell({ onSignOut }: { onSignOut: () => void }) {
  const nav = useNavigate()
  return (
    <div className="shell">
      <div className="column">
        <header className="topbar">
          <img className="mark" src="/assets/brand/mark-inverse.svg" alt="" />
          <h1>Teacher</h1>
          <span className="spacer" />
          <button title="Sign out" aria-label="Sign out"
                  onClick={() => { auth.signOut(); onSignOut(); nav('/') }}>
            <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor">
              <path d="M10 17v-2H4V9h6V7l5 5zM14 3h5a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-5v-2h5V5h-5z" />
            </svg>
          </button>
        </header>
        <main className="main" style={{ paddingBottom: 'var(--sp-6)' }}>
          <div className="wrap">
            <Routes>
              <Route path="/" element={<Classes />} />
              <Route path="/class/:id/register" element={<Register />} />
              <Route path="/class/:id/followups" element={<Followups />} />
              <Route path="/class/:id/fees" element={<Fees />} />
              <Route path="/class/:id/students" element={<Roster />} />
              <Route path="/class/:id/student/:sid" element={<Student />} />
              <Route path="/class/:id/add" element={<AddStudent />} />
              <Route path="/class/:id/promote" element={<Promote />} />
              <Route path="/class/:id/records" element={<Records />} />
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </div>
        </main>
      </div>
    </div>
  )
}

function App() {
  const [signedIn, setSignedIn] = useState(() => Boolean(tokens.access))
  return signedIn
    ? <Shell onSignOut={() => setSignedIn(false)} />
    : <SignIn onDone={() => setSignedIn(true)} />
}

// <Avatar> needs this app's auth to pull a photograph; registered once, at start-up.
setPhotoFetcher(apiBlob)

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <BrowserRouter basename="/staff">
      <App />
    </BrowserRouter>
  </StrictMode>,
)
