import { useEffect, useState } from 'react'
import { useJson } from '../hooks/useJson'
import { send } from '../http/send'
import type { PriceMode, Settings } from '../http/types'
import { ExternalLink } from '../ui/ExternalLink'
import { formatCoins } from '../ui/format'

const card = 'flex flex-col gap-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800'
const field = 'rounded border border-zinc-300 bg-transparent px-2 py-1 dark:border-slate-700'
const button = 'self-start rounded bg-zinc-900 px-3 py-1.5 text-sm text-white disabled:opacity-50 dark:bg-slate-100 dark:text-slate-900'

/** Réglages d'un profil (docs/spec.md § 5, écran 5). */
export function SettingsPage({ slug }: { slug: string }) {
  const url = `/api/profiles/${slug}/settings`
  const loaded = useJson<Settings>(url)
  const [settings, setSettings] = useState<Settings | null>(null)
  useEffect(() => {
    if (loaded.data) setSettings(loaded.data)
  }, [loaded.data])

  if (loaded.error) return <p>Impossible de charger les réglages.</p>
  if (!settings) return <p className="text-zinc-500">Chargement…</p>

  return (
    <div className="flex max-w-2xl flex-col gap-6">
      <ApiKeySection slug={slug} settings={settings} onChange={setSettings} />
      <ValuesSection url={url} settings={settings} onChange={setSettings} />
    </div>
  )
}

function ApiKeySection({ slug, settings, onChange }: { slug: string; settings: Settings; onChange: (s: Settings) => void }) {
  const [key, setKey] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const url = `/api/profiles/${slug}/api-key`
  const current = settings.apiKey

  const save = async () => {
    setBusy(true)
    setError(null)
    try {
      onChange((await send<Settings>('PUT', url, { apiKey: key }))!)
      setKey('')
    } catch (e) {
      setError((e as Error).message)
    } finally {
      setBusy(false)
    }
  }
  const remove = async () => {
    setBusy(true)
    try {
      await send('DELETE', url)
      onChange({ ...settings, apiKey: null })
    } catch (e) {
      setError((e as Error).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className={card} aria-labelledby="api-key-title">
      <h2 id="api-key-title" className="font-semibold text-zinc-900 dark:text-slate-100">
        Clé GW2
      </h2>
      {current ? (
        <div className="flex flex-col gap-1 text-sm">
          <p>
            Compte <strong>{current.account}</strong>, clé enregistrée le {new Date(current.updatedAt).toLocaleDateString('fr-FR')}.
          </p>
          {current.missing.length > 0 ? (
            <p className="text-amber-700 dark:text-amber-400">
              ⚠ Droits manquants : {current.missing.join(', ')}. Une clé GW2 ne se modifie pas : il faut en créer une nouvelle.
            </p>
          ) : (
            <p className="text-zinc-500 dark:text-slate-400">Tous les droits nécessaires sont présents.</p>
          )}
          <button type="button" onClick={remove} disabled={busy} className="self-start text-sm underline">
            Supprimer la clé
          </button>
        </div>
      ) : (
        <div className="flex flex-col gap-1 text-sm">
          <p>Aucune clé : sans elle, l’appli ne connaît pas ton stock.</p>
          <p>
            À créer sur <ExternalLink href="https://account.arena.net/applications">account.arena.net/applications</ExternalLink>, avec les
            droits : {settings.requiredPermissions.map((p, i) => (
              <span key={p}>
                {i > 0 && ', '}
                <code>{p}</code>
              </span>
            ))}
            .
          </p>
        </div>
      )}
      <label className="flex flex-col gap-1 text-sm">
        {current ? 'Remplacer par une nouvelle clé' : 'Clé d’API GW2'}
        <input type="password" autoComplete="off" value={key} onChange={(e) => setKey(e.target.value)} className={`${field} font-mono`} aria-label="Clé d’API GW2" />
      </label>
      <button type="button" onClick={save} disabled={busy || key.trim() === ''} className={button}>
        Vérifier et enregistrer
      </button>
      {error && <p className="text-sm text-red-700 dark:text-red-400">{error}</p>}
      <p className="text-xs text-zinc-500 dark:text-slate-400">La clé est chiffrée sur le serveur et n’est jamais réaffichée.</p>
    </section>
  )
}

function ValuesSection({ url, settings, onChange }: { url: string; settings: Settings; onChange: (s: Settings) => void }) {
  const [stone, setStone] = useState(String(settings.stoneValue))
  const [crystal, setCrystal] = useState(String(settings.crystalValue))
  const [mode, setMode] = useState<PriceMode>(settings.priceMode)
  const [status, setStatus] = useState<string | null>(null)
  const valid = (v: string) => /^\d+$/.test(v)

  const save = async () => {
    setStatus(null)
    try {
      onChange((await send<Settings>('PUT', url, { stoneValue: Number(stone), crystalValue: Number(crystal), priceMode: mode }))!)
      setStatus('Enregistré.')
    } catch (e) {
      setStatus((e as Error).message)
    }
  }

  const coinField = (label: string, value: string, set: (v: string) => void, help: string) => (
    <label className="flex flex-col gap-1 text-sm">
      {label}
      <span className="flex items-center gap-2">
        <input type="number" min={0} value={value} onChange={(e) => set(e.target.value)} aria-label={label} className={`${field} w-32 tabular-nums`} />
        <span className="text-zinc-500 dark:text-slate-400">{valid(value) ? formatCoins(Number(value)) : '—'}</span>
      </span>
      <span className="text-xs text-zinc-500 dark:text-slate-400">{help}</span>
    </label>
  )

  return (
    <section className={card} aria-labelledby="values-title">
      <h2 id="values-title" className="font-semibold text-zinc-900 dark:text-slate-100">
        Valeurs et prix
      </h2>
      {coinField('Pierre philosophale (cuivres)', stone, setStone, '0 si tu as des éclats d’esprit à ne plus savoir qu’en faire.')}
      {coinField('Cristal mystique (cuivres)', crystal, setCrystal, 'Utilisé par les promotions de poussière.')}
      <fieldset className="flex flex-col gap-1 text-sm">
        <legend className="mb-1">Mode de prix par défaut</legend>
        <div role="radiogroup" className="flex self-start rounded ring-1 ring-zinc-300 dark:ring-slate-700">
          {(['instant', 'patient'] as const).map((m) => (
            <button
              key={m}
              type="button"
              role="radio"
              aria-checked={mode === m}
              onClick={() => setMode(m)}
              className={`px-3 py-1 ${mode === m ? 'bg-zinc-900 text-white dark:bg-slate-100 dark:text-slate-900' : ''}`}
            >
              {m === 'instant' ? 'Immédiat' : 'Patient'}
            </button>
          ))}
        </div>
      </fieldset>
      <button type="button" onClick={save} disabled={!valid(stone) || !valid(crystal)} className={button}>
        Enregistrer les valeurs
      </button>
      {status && <p className="text-sm">{status}</p>}
    </section>
  )
}
