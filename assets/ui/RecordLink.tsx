/** Lien vers la saisie du résultat d'une promotion (navigation interne au clic). */
export function RecordLink({ href, onClick }: { href: string; onClick: () => void }) {
  return (
    <a
      href={href}
      onClick={(e) => {
        e.preventDefault()
        onClick()
      }}
      className="mt-1 inline-block text-xs font-medium text-sky-700 hover:underline dark:text-sky-400"
    >
      Saisir le résultat
    </a>
  )
}
