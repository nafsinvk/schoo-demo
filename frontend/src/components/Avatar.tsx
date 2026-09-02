import { useEffect, useState } from 'react'
import { initials } from '../lib/format'

/**
 * A student's photograph, falling back to their initials.
 *
 * Photographs live outside the document root and are served only through an
 * authenticated endpoint, so `<img src="…">` cannot fetch one — the browser sends no
 * Authorization header on an image request. The photo is fetched as a blob with the
 * token attached and handed to the img as an object URL, which is revoked on unmount so
 * a long roster does not leak one per row.
 *
 * `has_photo` comes from the list payload, so a roster of thirty students where nobody
 * has a photograph makes zero image requests.
 *
 * The state variants exist because the register uses this disc to carry the mark: on a
 * marked row the disc is filled in the state colour and shows a glyph, so the state is
 * never conveyed by colour alone.
 */
type State = 'present' | 'late' | 'absent'

const GLYPH: Record<State, string> = { present: '✓', late: '!', absent: '—' }

export const Avatar = ({ name, src, hasPhoto, state, size = 38 }: {
  name: string
  /** Authenticated URL of the photograph, e.g. `/classes/3/students/9/photo`. */
  src?: string
  hasPhoto?: boolean
  state?: State
  size?: number
}) => {
  const [url, setUrl] = useState<string | null>(null)

  useEffect(() => {
    // A marked row shows the glyph, not the face — the mark is the information there.
    if (!hasPhoto || !src || state) return
    let dead = false
    let objectUrl: string | null = null

    fetchPhoto(src)
      .then(blob => {
        if (dead || !blob) return
        objectUrl = URL.createObjectURL(blob)
        setUrl(objectUrl)
      })
      .catch(() => { /* a missing photo is not an error worth showing */ })

    return () => {
      dead = true
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [src, hasPhoto, state])

  const cls = `disc${state ? ` disc-${state}` : ''}${url ? ' disc-photo' : ''}`
  const style = { width: size, height: size, fontSize: size < 34 ? 11.5 : 12.5 }

  return (
    <span className={cls} style={style} aria-hidden="true">
      {state
        ? GLYPH[state]
        : url
          ? <img src={url} alt="" />
          : initials(name || '?')}
    </span>
  )
}

/** Shared by both apps; each passes its own token getter through `authFetch`. */
let authFetch: (path: string) => Promise<Response> = async () => new Response(null, { status: 401 })
export const setPhotoFetcher = (f: typeof authFetch) => { authFetch = f }

async function fetchPhoto(path: string): Promise<Blob | null> {
  const r = await authFetch(path)
  return r.ok ? await r.blob() : null
}
