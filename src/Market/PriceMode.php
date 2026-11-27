<?php

namespace App\Market;

/** docs/spec.md § 4, Prix. */
enum PriceMode: string
{
    /** Vendre aux ordres d'achat, acheter aux offres de vente, en descendant le carnet. */
    case Instant = 'instant';
    /** Vendre 1 c sous la meilleure offre, acheter 1 c au-dessus du meilleur ordre. */
    case Patient = 'patient';
}
