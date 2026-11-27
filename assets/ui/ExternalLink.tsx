import type { ReactNode } from 'react'

/** Lien vers un autre site : nouvel onglet, sans accès à cette page. */
export function ExternalLink({ href, children }: { href: string; children: ReactNode }) {
  return (
    <a href={href} target="_blank" rel="noopener noreferrer" className="underline">
      {children}
    </a>
  )
}
