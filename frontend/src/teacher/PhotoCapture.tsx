import { useEffect, useRef, useState } from 'react'
import { api, tokens } from './api'
import { Banner } from '../components/ui'

/**
 * Take or choose a student's photograph, crop it square, and store it.
 *
 * Cropping happens here rather than on the server for a practical reason: a phone camera
 * frame is several megabytes and mostly not the child. Cropping and downscaling to 512px
 * before upload turns a 4MB post into roughly 60KB, which matters on a school's wifi.
 * The server re-encodes anyway, so this is a courtesy, not the security boundary.
 *
 * getUserMedia needs a secure context, so on plain http the camera is simply unavailable
 * and the file picker is the whole interface. Saying so is better than a button that
 * silently does nothing.
 */
export default function PhotoCapture({ classId, studentId, hasPhoto, onChange }:
  { classId: string; studentId: string; hasPhoto: boolean; onChange: (has: boolean) => void }) {

  const video = useRef<HTMLVideoElement>(null)
  const file = useRef<HTMLInputElement>(null)
  const [stream, setStream] = useState<MediaStream | null>(null)
  const [preview, setPreview] = useState<string | null>(null)   // cropped, ready to save
  const [current, setCurrent] = useState<string | null>(null)   // what is stored now
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ tone: 'ok' | 'danger'; text: string } | null>(null)

  const cameraPossible = typeof navigator !== 'undefined'
    && !!navigator.mediaDevices?.getUserMedia && window.isSecureContext

  // An <img> cannot send a bearer token, so fetch the bytes and make a blob URL.
  useEffect(() => {
    if (!hasPhoto) { setCurrent(null); return }
    let url: string | null = null
    fetch(`/api/v1/teacher/classes/${classId}/students/${studentId}/photo`,
          { headers: { Authorization: `Bearer ${tokens.access}` } })
      .then(r => r.ok ? r.blob() : null)
      .then(b => { if (b) { url = URL.createObjectURL(b); setCurrent(url) } })
      .catch(() => {})
    return () => { if (url) URL.revokeObjectURL(url) }
  }, [classId, studentId, hasPhoto])

  useEffect(() => () => { stream?.getTracks().forEach(t => t.stop()) }, [stream])

  async function openCamera() {
    setNote(null)
    try {
      const s = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 1280 } },
        audio: false,
      })
      setStream(s)
      if (video.current) { video.current.srcObject = s; await video.current.play() }
    } catch {
      setNote({ tone: 'danger', text: 'The camera is not available. You can choose a photo instead.' })
    }
  }

  function stopCamera() {
    stream?.getTracks().forEach(t => t.stop())
    setStream(null)
  }

  /** Centre-crop to a square and downscale to 512, the size the server stores. */
  function squareFrom(source: CanvasImageSource, w: number, h: number): string {
    const side = Math.min(w, h)
    const canvas = document.createElement('canvas')
    canvas.width = canvas.height = 512
    const ctx = canvas.getContext('2d')!
    ctx.drawImage(source, (w - side) / 2, (h - side) / 2, side, side, 0, 0, 512, 512)
    return canvas.toDataURL('image/jpeg', 0.85)
  }

  function shoot() {
    const v = video.current
    if (!v) return
    setPreview(squareFrom(v, v.videoWidth, v.videoHeight))
    stopCamera()
  }

  function chooseFile(e: React.ChangeEvent<HTMLInputElement>) {
    const f = e.target.files?.[0]
    if (!f) return
    const img = new Image()
    img.onload = () => { setPreview(squareFrom(img, img.naturalWidth, img.naturalHeight)); URL.revokeObjectURL(img.src) }
    img.onerror = () => setNote({ tone: 'danger', text: 'That file could not be read as an image.' })
    img.src = URL.createObjectURL(f)
  }

  async function save() {
    if (!preview) return
    setBusy(true); setNote(null)
    try {
      await api(`/classes/${classId}/students/${studentId}/photo`,
        { method: 'POST', body: JSON.stringify({ image: preview }) })
      setCurrent(preview); setPreview(null); onChange(true)
      setNote({ tone: 'ok', text: 'Photo saved.' })
    } catch (e: any) { setNote({ tone: 'danger', text: e.message }) }
    finally { setBusy(false) }
  }

  async function remove() {
    setBusy(true); setNote(null)
    try {
      await api(`/classes/${classId}/students/${studentId}/photo`, { method: 'DELETE' })
      setCurrent(null); onChange(false)
      setNote({ tone: 'ok', text: 'Photo removed.' })
    } catch (e: any) { setNote({ tone: 'danger', text: e.message }) }
    finally { setBusy(false) }
  }

  return (
    <div className="stack">
      {note && <Banner tone={note.tone}>{note.text}</Banner>}

      <div className="photo-stage">
        {stream ? (
          <video ref={video} playsInline muted />
        ) : preview ? (
          <img src={preview} alt="New photo" />
        ) : current ? (
          <img src={current} alt="Current photo" />
        ) : (
          <div className="photo-empty">No photo yet</div>
        )}
      </div>

      {stream ? (
        <div className="row" style={{ gap: 8 }}>
          <button className="btn btn-primary" style={{ flex: 1 }} onClick={shoot}>Take photo</button>
          <button className="btn btn-quiet" onClick={stopCamera}>Cancel</button>
        </div>
      ) : preview ? (
        <div className="row" style={{ gap: 8 }}>
          <button className="btn btn-primary" style={{ flex: 1 }} disabled={busy} onClick={save}>
            {busy ? 'Saving…' : 'Save photo'}
          </button>
          <button className="btn btn-quiet" onClick={() => setPreview(null)}>Discard</button>
        </div>
      ) : (
        <div className="stack" style={{ gap: 8 }}>
          {cameraPossible && (
            <button className="btn btn-primary" onClick={openCamera}>Use the camera</button>
          )}
          <button className="btn btn-quiet" onClick={() => file.current?.click()}>
            Choose a photo
          </button>
          {!cameraPossible && (
            <p className="tiny" style={{ margin: 0 }}>
              The camera needs a secure (https) connection, so it is unavailable here.
            </p>
          )}
          {current && (
            <button className="btn btn-quiet" disabled={busy} onClick={remove}>Remove photo</button>
          )}
        </div>
      )}

      <input ref={file} type="file" accept="image/*" capture="environment"
             hidden onChange={chooseFile} />

      <p className="tiny" style={{ margin: 0 }}>
        Stored outside the website and only shown to staff and the child's own parent.
      </p>
    </div>
  )
}
