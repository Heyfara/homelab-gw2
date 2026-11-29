<?php

namespace App\Silveress;

final readonly class ParseResult
{
    /**
     * @param list<Measurement>     $measurements
     * @param array<string, string> $rejections   raison par « fichier:ligne »
     */
    public function __construct(
        public array $measurements,
        public array $rejections,
    ) {
    }
}
