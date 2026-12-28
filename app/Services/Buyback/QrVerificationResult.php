<?php

namespace App\Services\Buyback;

final readonly class QrVerificationResult
{
    public function __construct(
        public ?string $link,
        public ?string $productionCode,
        public ?string $weight,
        public ?string $purity,
        public ?string $authenticity,
        public ?string $productName,
        public ?string $collection,
        public ?string $series,
        public ?string $sku,
        public string $itemCoreCode,
        public QrVerificationSource $source,
    ) {}

    /**
     * @return array{
     *     link: ?string,
     *     production_code: ?string,
     *     weight: ?string,
     *     purity: ?string,
     *     authenticity: ?string,
     *     product_name: ?string,
     *     collection: ?string,
     *     series: ?string,
     *     sku: ?string,
     *     item_core_code: string,
     *     source_type: string
     * }
     */
    public function toState(): array
    {
        return [
            'link' => $this->link,
            'production_code' => $this->productionCode,
            'weight' => $this->weight,
            'purity' => $this->purity,
            'authenticity' => $this->authenticity,
            'product_name' => $this->productName,
            'collection' => $this->collection,
            'series' => $this->series,
            'sku' => $this->sku,
            'item_core_code' => $this->itemCoreCode,
            'source_type' => $this->source->value,
        ];
    }
}
