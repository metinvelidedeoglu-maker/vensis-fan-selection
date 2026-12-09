<?php
declare(strict_types=1);

// An internal numbered quotation is a Project Cloud state change. It does not
// send a quotation, publish a customer document or create an order.
function agent_prepare_quotation_conversion(array $payload, string $identity): array
{
    if (($payload['operation'] ?? '') !== 'update' || !is_array($payload['project'] ?? null)
        || ($payload['project']['status'] ?? '') !== 'quoted'
        || array_diff(array_keys($payload['project']), ['id', 'status'])
        || array_diff(array_keys($payload), ['project', 'operation', 'convertToQuotation', 'expectedUpdatedAt', 'sourceHash', 'draftId'])) {
        throw new AgentApiException('Conversion accepts only a saved project and its exact version.', 422);
    }
    $id = project_id($payload['project']['id'] ?? null);
    $saved = agent_read_project(['projectId' => $id], $identity);
    $project = $saved['project'];
    if (($project['updatedAt'] ?? '') !== ($payload['expectedUpdatedAt'] ?? null)
        || ($project['status'] ?? '') !== 'draft' || !empty($project['meta']['lastQuotationNumber'])
        || !empty($project['meta']['orders']) || empty($project['items']) || empty($saved['quoteDraft'])) {
        throw new AgentApiException('A current unnumbered draft with a stored quotation is required.', 409);
    }
    $net = 0.0;
    foreach ($project['items'] as $item) {
        $net += (float)$item['price'] * (int)$item['quantity'] * (1 - (float)($item['discountPercent'] ?? 0) / 100);
    }
    if (!isset($saved['quoteDraft']['totals']['netTotal']) || abs(round($net, 2) - (float)$saved['quoteDraft']['totals']['netTotal']) > 0.011) {
        throw new AgentApiException('The saved draft and project totals differ.', 409);
    }
    $hash = agent_payload_hash($project);
    if ((isset($payload['sourceHash']) && $hash !== $payload['sourceHash'])
        || (isset($payload['draftId']) && $saved['draftId'] !== $payload['draftId'])) {
        throw new AgentApiException('The project or quotation draft changed.', 409);
    }
    return ['operation'=>'update', 'convertToQuotation'=>true, 'project'=>['id'=>$id,'status'=>'quoted'],
        'expectedUpdatedAt'=>$project['updatedAt'], 'sourceHash'=>$hash, 'draftId'=>$saved['draftId']];
}

function agent_store_quotation_conversion(array &$state, array $prepared, array $payload, string $token, string $identity, array $config, array $grant): array
{
    $id = $prepared['project']['id'];
    $project = $state['projects'][$id] ?? null;
    $draftId = $prepared['draftId'];
    $storedDraft = $state['agentDrafts'][$draftId] ?? null;
    if (!is_array($project) || agent_payload_hash($project) !== $prepared['sourceHash']
        || ($storedDraft['requestedBy'] ?? '') !== $identity || ($storedDraft['projectId'] ?? '') !== $id) {
        throw new AgentApiException('The saved project changed before conversion.', 409);
    }
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    if ($now <= new DateTimeImmutable($project['updatedAt'])) {
        $now = (new DateTimeImmutable($project['updatedAt']))->modify('+1 millisecond');
    }
    $updated = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    $base = 'VNS-' . $now->setTimezone(new DateTimeZone('Europe/Istanbul'))->format('ymd-His');
    $used = array_column(array_column($state['projects'], 'meta'), 'lastQuotationNumber');
    $used = array_merge($used, array_column($state['agentReceipts'] ?? [], 'quotationNumber'));
    $number = $base;
    for ($n = 2; in_array($number, $used, true); $n++) {
        $number = $base . '-' . $n;
    }
    agent_consume_approval_grant($token, $identity, 'project.write', $payload, $config);
    $project['status'] = $project['meta']['status'] = 'quoted';
    $project['meta']['lastQuotationNumber'] = $number;
    $project['updatedAt'] = $updated;
    $state['projects'][$id] = $project;
    $state['agentReceipts'][$grant['rid']] = ['requestId'=>$grant['rid'], 'projectId'=>$id,
        'draftId'=>$draftId, 'requestedBy'=>$identity, 'payloadHash'=>agent_payload_hash($payload),
        'storedAt'=>$updated, 'quotationNumber'=>$number];
    return ['stored'=>true, 'project'=>$project, 'quoteDraft'=>$storedDraft['draft'], 'draftId'=>$draftId,
        'approvalRequestId'=>$grant['rid'], 'operation'=>'update', 'quotationNumber'=>$number];
}
