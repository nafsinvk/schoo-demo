import { StrictMode, useState } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter, Routes, Route, NavLink, Navigate } from 'react-router-dom'
import { tokens, apiBlob } from './lib/api'
import { setPhotoFetcher } from './components/Avatar'
import { Icon } from './components/ui'
import SignIn from './screens/SignIn'
import Home from './screens/Home'
import Fees from './screens/Fees'
import ChildDetail from './screens/ChildDetail'
import Profile from './screens/Profile'
// The design tokens, bundled rather than linked.
//
// They used to be a plain <link> to /css/tokens.css while the app's own CSS was
// content-hashed. The host serves that file with a seven-day cache, so a returning
// browser paired brand-new component CSS with a week-old token file: any token added
// since their last visit resolved to nothing, and the rules using it silently did
// nothing. Bundling makes the two travel together under one hash.
import '../../css/tokens.css'
import './app.css'

function Shell({ onSignOut }: { onSignOut: () => void }) {
  return (
    <div className="shell">
      {/* Bottom tabs on a phone, a rail on a wide screen — same markup, moved by CSS. */}
      <nav className="tabs" aria-label="Sections">
        <div className="rail-brand">
          <img src="/assets/brand/mark.svg" alt="" />
          <span>Schoo</span>
        </div>
        <NavLink to="/" end><Icon name="home" />Children</NavLink>
        <NavLink to="/fees"><Icon name="wallet" />Fees</NavLink>
        <NavLink to="/profile"><Icon name="user" />You</NavLink>
      </nav>

      <div className="column">
        <header className="topbar">
          <img className="mark" src="/assets/brand/mark-inverse.svg" alt="" />
          <h1>Parent Portal</h1>
          <span className="spacer" />
        </header>

        <main className="main">
          <div className="wrap">
            <Routes>
              <Route path="/" element={<Home />} />
              <Route path="/fees" element={<Fees />} />
              <Route path="/child/:id" element={<ChildDetail />} />
              <Route path="/profile" element={<Profile onSignOut={onSignOut} />} />
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </div>
        </main>
      </div>
    </div>
  )
}

function App() {
  // A token in storage is enough to render the shell. If it turns out to be stale the
  // first API call refreshes it, and only a failed refresh returns here — so a returning
  // parent does not see the sign-in form flash before their data appears.
  const [signedIn, setSignedIn] = useState(() => Boolean(tokens.access))

  return signedIn
    ? <Shell onSignOut={() => setSignedIn(false)} />
    : <SignIn onDone={() => setSignedIn(true)} />
}

// <Avatar> needs this app's auth to pull a photograph; registered once, at start-up.
setPhotoFetcher(apiBlob)

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <BrowserRouter basename="/portal">
      <App />
    </BrowserRouter>
  </StrictMode>,
)
