<?php

namespace App\Market;

/**
 * Taxes du comptoir sur une vente (docs/spec.md § 4) : 5 % de frais d'annonce
 * et 10 % de frais de change, y compris pour une vente immédiate à un ordre
 * d'achat. Chaque frais est arrondi séparément au cuivre le plus proche
 * (0,5 vers le haut), avec un minimum de 1 c. L'achat n'est pas taxé.
 *
 * Montants en cuivres, pour un exemplaire.
 */
final class Fees
{
    public static function listing(int $price): int
    {
        return self::fee($price, 5);
    }

    public static function exchange(int $price): int
    {
        return self::fee($price, 10);
    }

    /** Ce que touche le vendeur pour un exemplaire vendu à $price. */
    public static function net(int $price): int
    {
        return $price - self::listing($price) - self::exchange($price);
    }

    private static function fee(int $price, int $percent): int
    {
        if ($price < 1) {
            throw new \InvalidArgumentException(\sprintf('Prix invalide : %d c.', $price));
        }

        return max(1, intdiv($price * $percent + 50, 100));
    }
}
