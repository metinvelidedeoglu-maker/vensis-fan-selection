<?php
declare(strict_types=1);

// Metin-approved catalogue addition, 2026-12-11.
// Keep in sync with data/accessories-catalog.js until the agent snapshot is rebuilt.
function agent_catalog_add_simflekstpvc_black_05(array $catalog): array
{
    $id = 'simflekstpvc-black-05';
    foreach ($catalog['accessories']['items'] ?? [] as $item) {
        if (($item['id'] ?? '') === $id) return $catalog;
    }
    if (!is_array($catalog['accessories']['items'] ?? null) ||
        strtoupper((string) ($catalog['accessories']['currency'] ?? '')) !== 'EUR') {
        throw new AgentApiException('Accessory catalogue is unavailable or has an unexpected currency.', 503);
    }
    $new = [
        'id' => $id,
        'model' => 'SIMFLEKSTPVC BLACK 05 (0.5mm)',
        'category' => 'Esnek Hava Kanalı',
        'manufacturer' => '',
        'price' => 40,
        'specs' => 'Birim: metre • 0,5 mm • Kelepçe dahil • Liste fiyatı: 40 EUR/m',
        'sourcePage' => '',
    ];
    $catalog['accessories']['items'][] = $new;
    $catalog['sourceHash'] = hash('sha256', (string) ($catalog['sourceHash'] ?? '') . "\0" . $id . "\0" . json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    return $catalog;
}
