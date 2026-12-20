<?php
declare(strict_types=1);

// Append keeps the approved payload compatible with existing connector schemas.
// The signed full-quote snapshot binds the operation, target version and resulting project.
function agent_validate_catalog_append(array $payload, array $stored, array $proposed): void
{
    $proof = $payload['quoteDraft']['catalogAppend'];
    if (($proof['projectId'] ?? null) !== $stored['id']
        || ($proof['expectedUpdatedAt'] ?? null) !== ($payload['expectedUpdatedAt'] ?? null)
        || ($proof['projectHash'] ?? null) !== agent_payload_hash($proposed)) {
        throw new AgentApiException('Catalog append does not match the signed project and version.', 403);
    }
    if ($stored['updatedAt'] !== $proof['expectedUpdatedAt'] || agent_payload_hash($stored) !== $proof['baseHash']) {
        throw new AgentApiException('Project changed. Read it again before appending catalog products.', 409);
    }
}

function agent_catalog_append_payload(array $draft, array $addition, array $options, string $identityId, array $config): array
{
    $version = project_timestamp($options['expectedUpdatedAt'] ?? null, 'expectedUpdatedAt');
    $read = agent_read_project(['projectId' => $addition['id']], $identityId);
    $stored = $read['project'];
    if ($stored['updatedAt'] !== $version) {
        throw new AgentApiException('Project changed. Read it again before appending catalog products.', 409);
    }
    if (!in_array($stored['status'], ['draft', 'quoted'], true) || $stored['meta']['orders']) {
        throw new AgentApiException('Catalog append requires a draft or quoted project without orders.', 403);
    }
    foreach ($draft['lines'] as $line) {
        if (($line['type'] ?? '') !== 'manual' && ($line['selectionMode'] ?? '') !== 'catalog') {
            throw new AgentApiException('Append requires catalog selections for all new fans.', 422);
        }
    }

    $currency = $draft['totals']['currency'];
    $baseTotal = 0;
    $savedLines = [];
    $ceiling = agent_discount_ceiling($config['identities'][$identityId] ?? [], $config);
    agent_assert_discount_ceiling(0, (float) $stored['meta']['globalDiscount'], $ceiling);
    foreach ($stored['items'] as $item) {
        $rate = (float) ($item['discountPercent'] ?? 0);
        agent_assert_discount_ceiling($rate, 0, $ceiling);
        if (strtoupper(($item['priceCurrency'] ?? '') ?: 'EUR') !== $currency) {
            throw new AgentApiException('A quotation draft cannot mix currencies.', 422);
        }
        $price = $item['price'] ?? 0;
        $quantity = $item['quantity'] ?? 1;
        $netUnit = $price * (1 - $rate / 100);
        $baseTotal += $netUnit * $quantity;
        // Older receipts and browser edits may have no matching quote snapshot.
        // Represent the actual stored rows, including custom items and linked accessories.
        $savedLines[] = array_merge($item, [
            'type' => $item['productType'] ?? $item['mode'] ?? 'custom',
            'quantity' => $quantity, 'currency' => $currency, 'listUnitPrice' => $price,
            'netUnitPrice' => $netUnit, 'lineTotal' => $netUnit * $quantity,
        ]);
    }
    $previous = $read['quoteDraft'];
    if (is_array($previous)) {
        // Preserve the original engineering and accessory detail when its rows are current.
        if (isset($previous['catalogAppend'])) {
            $matches = $previous['catalogAppend']['itemsHash'] === agent_payload_hash($stored['items']);
        } else {
            $oldItems = agent_project_from_draft($previous, $identityId, $config)['project']['items'];
            $matches = agent_payload_hash($oldItems) === agent_payload_hash($stored['items']);
        }
        if ($matches) {
            $savedLines = $previous['lines'];
        }
    }

    $project = $stored;
    // A nonempty note on an explicit append is part of the signed full result.
    if (!empty($draft['projectQuotationNote'])) {
        $project['meta']['quotationNote'] = $draft['notes'];
    }
    $used = array_fill_keys(array_column($stored['items'], 'itemKey'), true);
    $keys = [];
    $counter = 0;
    foreach ($addition['items'] as $item) {
        do {
            $key = 'catalog-line-' . ++$counter;
        } while (isset($used[$key]));
        $used[$key] = true;
        $keys[$item['itemKey']] = $key;
        $item['itemKey'] = $key;
        if (isset($item['parentItemKey'])) {
            $item['parentItemKey'] = $keys[$item['parentItemKey']];
        }
        $project['items'][] = $item;
    }
    $project = project_record($project);
    $snapshot = $draft;
    $baseHash = agent_payload_hash($stored);
    $snapshot['draftId'] = 'draft_' . substr(hash('sha256', $baseHash . '|' . $draft['draftId']), 0, 24);
    $snapshot['project'] = ['name' => $stored['name'], 'reference' => $stored['reference'], 'contact' => $stored['contact']];
    $snapshot['customer'] = $previous['customer'] ?? $draft['customer'];
    $snapshot['notes'] = !empty($draft['projectQuotationNote']) ? $draft['notes'] : ($stored['meta']['quotationNote'] ?? $previous['notes'] ?? $draft['notes']);
    $snapshot['lines'] = array_merge($savedLines, $draft['lines']);
    $snapshot['totals']['netTotal'] += $baseTotal;
    $snapshot['catalogAppend'] = [
        'projectId' => $project['id'], 'expectedUpdatedAt' => $version,
        'baseHash' => $baseHash, 'projectHash' => agent_payload_hash($project),
        'itemsHash' => agent_payload_hash($project['items']), 'addedItemCount' => count($addition['items']),
    ];
    return [
        'operation' => 'update', 'expectedUpdatedAt' => $version, 'project' => $project,
        'quoteDraft' => $snapshot,
        'quoteDraftSignature' => hash_hmac('sha256', $identityId . '|' . agent_payload_hash($snapshot), $config['signing_key']),
    ];
}
