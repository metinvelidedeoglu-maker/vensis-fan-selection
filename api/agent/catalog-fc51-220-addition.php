<?php
declare(strict_types=1);

// Metin-approved catalogue prices, 2026-12-20.
// Keep in sync with data/accessories-catalog.js until the agent snapshot is rebuilt.
function agent_catalog_add_fc51_220(array $catalog): array
{
    if (!is_array($catalog['accessories']['items'] ?? null) ||
        strtoupper((string) ($catalog['accessories']['currency'] ?? '')) !== 'EUR') {
        throw new AgentApiException('Accessory catalogue is unavailable or has an unexpected currency.', 503);
    }
    $additions = [
        [
            'id' => 'fc51-220-075',
            'model' => 'FC-51 - 220V - 0,75kW Frekans İnverteri',
            'category' => 'Frekans İnverteri',
            'manufacturer' => 'VLT',
            'price' => 500,
            'specs' => '220 V • 0,75 kW',
            'sourcePage' => '',
        ],
        [
            'id' => 'fc51-220-150',
            'model' => 'FC-51 - 220V - 1,5kW Frekans İnverteri',
            'category' => 'Frekans İnverteri',
            'manufacturer' => 'VLT',
            'price' => 600,
            'specs' => '220 V • 1,5 kW',
            'sourcePage' => '',
        ],
    ];
    $anchor = 'fc51-220-055';
    foreach ($additions as $new) {
        $id = $new['id'];
        $ids = array_column($catalog['accessories']['items'], 'id');
        if (!in_array($id, $ids, true)) {
            $index = array_search($anchor, $ids, true);
            $offset = $index === false ? count($ids) : $index + 1;
            array_splice($catalog['accessories']['items'], $offset, 0, [$new]);
            $catalog['sourceHash'] = hash('sha256', (string) ($catalog['sourceHash'] ?? '') . "\0" . $id . "\0" . json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }
        $anchor = $id;
    }
    return $catalog;
}
