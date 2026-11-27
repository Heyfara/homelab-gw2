<?php

namespace App\Promotion;

use App\Catalog\Catalog;
use App\Catalog\ItemNames;

/** JSON de la comparaison des options ; reflété par assets/http/types.ts. */
final readonly class OptionPresenter
{
    public function __construct(
        private Catalog $catalog,
        private ItemNames $names,
    ) {
    }

    /** @return array<string, mixed> */
    public function comparison(Comparison $c): array
    {
        $recommended = $c->recommended();

        return [
            'material' => $this->names->describe($this->catalog->item($c->itemId)),
            'quantity' => $c->quantity,
            'mode' => $c->mode->value,
            'pricesFetchedAt' => $c->pricesFetchedAt,
            'recommended' => array_search($recommended, $c->options, true),
            'options' => array_map($this->option(...), $c->options),
        ];
    }

    /** @return array<string, mixed> */
    private function option(Option $o): array
    {
        $range = static fn (?Range $r): ?array => null === $r ? null : ['p10' => $r->p10, 'median' => $r->median, 'p90' => $r->p90];
        $purchase = fn (Purchase $p): array => [
            'item' => $this->names->describe($this->catalog->item($p->itemId)),
            'quantity' => $p->quantity,
            'cost' => $p->cost,
        ];

        return [
            'kind' => $o->kind,
            'recipes' => array_map(function (string $id): array {
                $r = $this->catalog->recipe($id);

                return ['id' => $r->id, 'input' => $this->names->describe($r->input), 'output' => $this->names->describe($r->output), 'inputQuantity' => $r->inputQuantity];
            }, $o->recipes),
            'promotions' => $o->promotions,
            'available' => $o->available,
            'unavailableReason' => $o->unavailableReason,
            'value' => $range($o->value),
            'gain' => $range($o->gain),
            'secondPromotions' => $range($o->secondPromotions),
            'purchases' => array_map($purchase, $o->purchases),
            'bound' => array_map($purchase, $o->bound),
            'fromStock' => array_map($purchase, $o->fromStock),
            'unfilled' => $o->unfilled,
            'riskierThanSelling' => $o->riskierThanSelling,
            'inputUsed' => $o->inputUsed,
            'outputQuantity' => $range($o->outputQuantity),
        ];
    }
}
