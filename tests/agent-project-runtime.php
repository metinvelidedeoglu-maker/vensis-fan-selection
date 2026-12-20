<?php
declare(strict_types=1);
require $argv[1] . '/api/agent/project-domain.php';
set_exception_handler(static function(Throwable $error): void {
    fwrite(STDERR, get_class($error) . ': ' . $error->getMessage() . "\n" . $error->getTraceAsString() . "\n");
    exit(1);
});
$config = ['signing_key' => str_repeat('test-key-', 8), 'selection_token_ttl_seconds' => 1800,
    'approval_grant_ttl_seconds' => 900, 'approval_request_ttl_seconds' => 604800, 'maximum_discount_percent' => 0];
$checks = 0;
function check(bool $condition, string $label): void {
    global $checks;
    if (!$condition) { throw new RuntimeException($label); }
    $checks++;
}
function denied(callable $call, int $status, string $label): void {
    try { $call(); } catch (AgentApiException $error) { check($error->httpStatus === $status, $label . ': ' . $error->getMessage()); return; }
    throw new RuntimeException($label . ' was not blocked');
}
function approval(array $payload, array $config, string $key): array {
    $r = agent_create_approval_request(['action' => 'project.write', 'summary' => 'test', 'reason' => 'test',
        'payload' => $payload, 'idempotencyKey' => $key], 'erman', $config);
    agent_review_approval(['requestId' => $r['approval']['requestId'], 'decision' => 'approved'], 'metin_approver', $config);
    return agent_approval_status(['requestId' => $r['approval']['requestId']], 'erman', ['approval:request'], $config);
}
$flat = ['project' => ['name' => 'deneme', 'customerName' => 'deneme', 'preparedBy' => 'deneme',
    'model' => 'AXW/ATEX 35-4M-0.18', 'airflowM3h' => 1500, 'pressurePa' => 100, 'quantity' => 1,
    'currency' => 'EUR', 'quoteDraftId' => 'draft_801257e1db65a19bcd2be254']];
$prepared = agent_prepare_project_write($flat, 'erman', $config);
check(preg_match('/^prj_[a-f0-9]{24}$/', $prepared['project']['id']) === 1, 'new project gets a valid server ID');
check($prepared['project']['items'][0]['price'] === 1244.8, 'price comes from catalogue');
check($prepared['quoteDraft']['lines'][0]['seriesTitle'] === 'Axial Wall Type Ex-proof Fans', 'draft preserves the catalogue series title');
check($prepared['quoteDraft']['lines'][0]['image'] === 'assets/products/AXW-ATEX.webp', 'draft preserves the catalogue image');
check($prepared['project']['items'][0]['series'] === 'Axial Wall Type Ex-proof Fans', 'project uses the descriptive product title');
check($prepared['project']['items'][0]['seriesCode'] === 'AXW/ATEX', 'project separately preserves the technical series code');
check($prepared['project']['items'][0]['seriesTitle'] === 'Axial Wall Type Ex-proof Fans', 'project preserves seriesTitle');
check($prepared['project']['items'][0]['image'] === 'assets/products/AXW-ATEX.webp', 'project preserves the catalogue image');
check($prepared['project']['meta']['preparedBy'] === 'deneme', 'preparer is preserved');
check($prepared['quoteDraft']['customer']['name'] === 'deneme', 'customer is preserved');
check($prepared['project']['items'][0]['required'] === ['q' => 1500, 'p' => 100], 'required duty is mapped');
check(agent_prepare_project_write($flat, 'erman', $config)['project']['id'] === $prepared['project']['id'], 'retry uses the same ID');
check(agent_payload_hash(['q' => 1500.0]) === agent_payload_hash(['q' => 1500]), 'integer and integral float JSON numbers have the same hash');
check(agent_prepare_project_write(json_decode(json_encode($prepared), true), 'erman', $config)['project']['id'] === $prepared['project']['id'], 'draft proof survives JSON transport');

// Reproduce an already-approved legacy payload, without rewriting its hash.
$oldId = 'apr_legacy0000000000000001';
$legacyRecord = ['requestId' => $oldId, 'action' => 'project.write', 'status' => 'approved', 'summary' => 'test',
    'reason' => 'test', 'payload' => $flat, 'payloadHash' => agent_payload_hash($flat), 'requestedBy' => 'erman',
    'createdAt' => gmdate('c'), 'requestExpiresAt' => gmdate('c', time()+604800),
    'reviewedBy' => 'metin_approver', 'reviewedAt' => gmdate('c'), 'reviewedUnix' => time()];
agent_approval_store(static function(array $s) use($oldId,$legacyRecord): array { $s['requests'][$oldId]=$legacyRecord;return [$s,[],true]; });
$grant = agent_approval_grant($legacyRecord, $config);
$result = agent_store_project_write($prepared, $flat, $grant, 'erman', $config);
check($result['stored'] === true && $result['operation'] === 'create', 'approved legacy payload is stored');
$read = agent_read_project(['requestId' => $oldId], 'erman');
check($read['project']['id'] === $prepared['project']['id'], 'project is independently read back');
check($read['draftId'] === $prepared['quoteDraft']['draftId'], 'persistent draft is read back');
check($read['quoteDraft']['totals']['netTotal'] === 1244.8, 'persistent quote total matches');
check(count(project_store_read()['projects']) === 1, 'only one project exists');
$oldFull=$legacyRecord;$oldFull['requestId']='apr_oldfull000000000000001';$oldFull['status']='consumed';$oldFull['payload']=['project'=>$read['project']];
agent_approval_store(static function(array $s) use($oldFull): array { $s['requests'][$oldFull['requestId']]=$oldFull; return [$s,[],true]; });
check(agent_read_project(['requestId'=>$oldFull['requestId']],'erman')['project']['id']===$read['project']['id'], 'older approved projects can be read for updates');
denied(fn() => agent_store_project_write($prepared, $flat, $grant, 'erman', $config), 409, 'single-use grant replay');
check(count(project_store_read()['projects']) === 1, 'replay creates no duplicate');
denied(fn() => agent_read_project(['projectId' => $prepared['project']['id']], 'another_user'), 404, 'other identity cannot read');

$changed = $flat; $changed['project']['id'] = $prepared['project']['id']; $changed['project']['quantity'] = 2;
$changed['expectedUpdatedAt'] = $read['project']['updatedAt'];
$a = approval($changed, $config, 'update-1'); $p = $a['approval']['payload'];
$updated = agent_store_project_write(agent_prepare_project_write($p,'erman',$config),$p,$a['approvalGrant'],'erman',$config);
check($updated['operation'] === 'update' && $updated['project']['items'][0]['quantity'] === 2, 'explicit update changes one project');
check(count(project_store_read()['projects']) === 1, 'update does not create a project');
check($updated['quoteDraft']['totals']['netTotal'] === 2489.6, 'updated quote is stored atomically');

$stale = approval($changed, $config, 'stale-update'); $sp=$stale['approval']['payload'];
denied(fn() => agent_store_project_write(agent_prepare_project_write($sp,'erman',$config),$sp,$stale['approvalGrant'],'erman',$config),409,'stale update');
check(agent_approval_status(['requestId'=>$stale['approval']['requestId']],'erman',['approval:request'],$config)['approval']['status']==='approved','conflict does not consume approval');
$bad=$flat;$bad['project']['id']='../bad';$bad['expectedUpdatedAt']=$read['project']['updatedAt'];
denied(fn()=>agent_prepare_project_write($bad,'erman',$config),422,'malformed project ID');
$bad=$flat;$bad['project']['discountPercent']=30;
denied(fn()=>agent_prepare_project_write($bad,'erman',$config),403,'discount cannot be smuggled into legacy data');
$bad=$prepared;$bad['project']['items'][0]['price']=1;
denied(fn()=>agent_prepare_project_write($bad,'erman',$config),403,'signed quote price tampering');
$bad=$prepared;$bad['quoteDraft']['customer']['name']='different';
denied(fn()=>agent_prepare_project_write($bad,'erman',$config),403,'signed quote tampering');
$bad=$prepared;$bad['project']['meta']['status']='quoted';
denied(fn()=>agent_prepare_project_write($bad,'erman',$config),403,'quote publication status');

$createAgain=approval($flat,$config,'create-again');$cp=$createAgain['approval']['payload'];
denied(fn()=>agent_store_project_write(agent_prepare_project_write($cp,'erman',$config),$cp,$createAgain['approvalGrant'],'erman',$config),409,'existing ID is never overwritten by create');
$fresh=agent_create_approval_request(['action'=>'project.write','summary'=>'test','reason'=>'test','payload'=>$flat,'idempotencyKey'=>'same-key'],'erman',$config);
$retry=agent_create_approval_request(['action'=>'project.write','summary'=>'test','reason'=>'test','payload'=>$flat,'idempotencyKey'=>'same-key'],'erman',$config);
check($fresh['approval']['requestId']===$retry['approval']['requestId'],'approval retry uses the same request');
$different=$flat;$different['project']['quantity']=4;
denied(fn()=>agent_create_approval_request(['action'=>'project.write','summary'=>'test','reason'=>'test','payload'=>$different,'idempotencyKey'=>'same-key'],'erman',$config),409,'idempotency conflict');

$expired=$legacyRecord;$expired['reviewedUnix']=time()-901;$expiredToken=agent_approval_grant($expired,$config);
denied(fn()=>agent_verify_approval_grant($expiredToken,'erman','project.write',$flat,$config),403,'approval expiry preserved');
denied(fn()=>agent_verify_approval_grant($grant,'another_user','project.write',$flat,$config),403,'identity-bound grant');
$wrong=$flat;$wrong['project']['quantity']=10;
denied(fn()=>agent_verify_approval_grant($grant,'erman','project.write',$wrong,$config),403,'payload-bound grant');

// Reproduce the historical plug-in record shape, then repair presentation only.
$broken = project_store_mutate(static function(array &$state) use($prepared): array {
    $id = $prepared['project']['id'];
    $project = $state['projects'][$id];
    $project['status'] = 'quoted';
    $project['meta']['status'] = 'quoted';
    $project['items'][0]['series'] = 'AXW/ATEX';
    $project['items'][0]['description'] = 'Existing free note';
    $project['items'][0]['safetyWarning'] = 'ATEX: Zone 1 Gas / Zone 21 Dust';
    unset($project['items'][0]['seriesCode'], $project['items'][0]['seriesTitle'], $project['items'][0]['image']);
    $project['updatedAt'] = (new DateTimeImmutable($project['updatedAt']))->modify('+1 millisecond')->format('Y-m-d\TH:i:s.v\Z');
    $state['projects'][$id] = $project;
    return $project;
});
$protectedBefore = agent_payload_hash([
    'quantity' => $broken['items'][0]['quantity'], 'price' => $broken['items'][0]['price'],
    'discountPercent' => $broken['items'][0]['discountPercent'], 'required' => $broken['items'][0]['required'],
    'selected' => $broken['items'][0]['selected'], 'motorPower' => $broken['items'][0]['motorPower'],
    'status' => $broken['status'], 'description' => $broken['items'][0]['description'],
]);
$repairSource = $flat;
$repairSource['project']['quantity'] = 2;
$repairDraft = agent_legacy_project_draft($repairSource['project'], 'erman', $config);
$repairPayload = agent_project_from_draft($repairDraft, 'erman', $config, [
    'id' => $broken['id'], 'expectedUpdatedAt' => $broken['updatedAt'], 'updateMode' => 'catalog-presentation',
]);
check($repairPayload['updateMode'] === 'catalog-presentation', 'presentation repair is explicit');
check($repairPayload['project']['status'] === 'quoted', 'presentation repair preserves quoted status');
check($repairPayload['project']['items'][0]['series'] === 'Axial Wall Type Ex-proof Fans', 'presentation repair replaces code-only display');
check($repairPayload['project']['items'][0]['seriesCode'] === 'AXW/ATEX', 'presentation repair retains the technical code');
check($repairPayload['project']['items'][0]['image'] === 'assets/products/AXW-ATEX.webp', 'presentation repair restores the image');
check($repairPayload['project']['items'][0]['safetyWarning'] === '', 'presentation repair removes an unverified legacy ATEX claim');
$repairApproval = approval($repairPayload, $config, 'presentation-repair');
$rp = $repairApproval['approval']['payload'];
$repaired = agent_store_project_write(agent_prepare_project_write($rp, 'erman', $config), $rp, $repairApproval['approvalGrant'], 'erman', $config);
check(count(project_store_read()['projects']) === 1, 'presentation repair does not duplicate the project');
check(agent_payload_hash([
    'quantity' => $repaired['project']['items'][0]['quantity'], 'price' => $repaired['project']['items'][0]['price'],
    'discountPercent' => $repaired['project']['items'][0]['discountPercent'], 'required' => $repaired['project']['items'][0]['required'],
    'selected' => $repaired['project']['items'][0]['selected'], 'motorPower' => $repaired['project']['items'][0]['motorPower'],
    'status' => $repaired['project']['status'], 'description' => $repaired['project']['items'][0]['description'],
]) === $protectedBefore, 'presentation repair preserves commercial, duty, status and free-note data');

// User-supplied product notes use a separate, narrow update mode. This allows
// project ATEX requirements to be shown without treating them as catalogued
// certificate evidence or changing any commercial/selection field.
$catalogForNote = agent_catalog();
$noteModelMatches = array_values(array_filter($catalogForNote['models'], static fn(array $model): bool => $model['model'] === 'AXW/ATEX 35-4M-0.18'));
check(count($noteModelMatches) === 1, 'line-note fixture model is unique');
$noteModel = $noteModelMatches[0];
$noteToken = agent_selection_token([
    'sub' => 'erman', 'modelId' => $noteModel['id'], 'catalog' => $catalogForNote['sourceHash'],
    'required' => ['airflowM3h' => 1500, 'pressurePa' => 100],
    'selected' => ['airflowM3h' => 1500, 'pressurePa' => 100],
    'exp' => time() + (int) $config['selection_token_ttl_seconds'],
], $config);
$atexRequirement = "ATEX (project requirement): Zone 1 Gas / Zone 21 Dust\nII 2G Ex db IIC T4 Gb\nII 2D Ex tb IIIC T125°C Db\nFinal equipment marking must be verified against the manufacturer's certificate before order.";
$noteDraft = agent_quote_draft([
    'project' => ['name' => $repaired['project']['name']],
    'customer' => ['name' => 'deneme'],
    'lines' => [[
        'selectionToken' => $noteToken, 'quantity' => 2, 'discountPercent' => 0,
        'description' => $atexRequirement,
    ]],
], 'erman', ['maximum_discount_percent' => 0], $config);
check($noteDraft['lines'][0]['description'] === $atexRequirement, 'quote draft preserves the user-supplied line note');
$notePayload = agent_project_from_draft($noteDraft, 'erman', $config, [
    'id' => $repaired['project']['id'], 'expectedUpdatedAt' => $repaired['project']['updatedAt'], 'updateMode' => 'line-description',
]);
check($notePayload['project']['items'][0]['description'] === $atexRequirement, 'line-description update changes the product note');
$noteProtected = $notePayload['project'];
$noteProtected['items'][0]['description'] = $repaired['project']['items'][0]['description'];
$noteProtected['updatedAt'] = $repaired['project']['updatedAt'];
check(agent_payload_hash($noteProtected) === agent_payload_hash($repaired['project']), 'line-description update preserves every other project field');
$noteApproval = approval($notePayload, $config, 'line-description-update');
$np = $noteApproval['approval']['payload'];
$noted = agent_store_project_write(agent_prepare_project_write($np, 'erman', $config), $np, $noteApproval['approvalGrant'], 'erman', $config);
check($noted['project']['items'][0]['description'] === $atexRequirement, 'approved line description is stored');
check($noted['project']['status'] === 'quoted' && $noted['project']['items'][0]['quantity'] === 2, 'line description update preserves status and quantity');

// Mirror the ten Ford Otosan AXD/ATEX lines from the reported production record.
$fordSpecs = [
    ['AXD/ATEX 40-2T-1', 4000, 300, 4339, 353, 1529.6],
    ['AXD/ATEX 50-2T-3', 10000, 350, 10358, 376, 2062.4],
    ['AXD/ATEX 56-2T-4', 11000, 400, 12097, 484, 2456.0],
    ['AXD/ATEX 63-2T-5,5', 14000, 400, 15324, 479, 3059.2],
    ['AXD/ATEX 56-2T-4', 12000, 400, 12699, 448, 2456.0],
    ['AXD/ATEX 56-2T-4', 12000, 450, 12296, 472, 2456.0],
    ['AXD/ATEX 50-2T-3', 9000, 350, 9796, 415, 2062.4],
    ['AXD/ATEX 40-2T-1.5', 6000, 300, 6000, 300, 1636.8],
    ['AXD/ATEX 50-2T-3', 9000, 350, 9796, 415, 2062.4],
    ['AXD/ATEX 45-2T-2', 7000, 300, 7863, 379, 1888.0],
];
$catalog = agent_catalog();
$fordLines = [];
foreach ($fordSpecs as [$modelName, $rq, $rp, $sq, $sp, $price]) {
    $matches = array_values(array_filter($catalog['models'], static fn(array $model): bool => $model['model'] === $modelName));
    check(count($matches) === 1, 'Ford fixture model is unique: ' . $modelName);
    $model = $matches[0];
    check(abs((float) $model['pricing']['listPrice'] - $price) < 0.0001, 'Ford fixture price matches catalogue: ' . $modelName);
    $fordLines[] = ['selectionToken' => agent_selection_token([
        'sub' => 'erman', 'modelId' => $model['id'], 'catalog' => $catalog['sourceHash'],
        'required' => ['airflowM3h' => $rq, 'pressurePa' => $rp],
        'selected' => ['airflowM3h' => $sq, 'pressurePa' => $sp],
        'exp' => time() + (int) $config['selection_token_ttl_seconds'],
    ], $config), 'quantity' => 1, 'discountPercent' => 0];
}
$fordDraft = agent_quote_draft([
    'project' => ['name' => 'Ford Otosan Exproof Fan'],
    'customer' => ['name' => 'Javenis'], 'lines' => $fordLines,
], 'erman', ['maximum_discount_percent' => 0], $config);
$fordPayload = agent_project_from_draft($fordDraft, 'erman', $config);
check(count($fordDraft['lines']) === 10 && count($fordPayload['project']['items']) === 10, 'Ford fixture keeps all ten lines');
check(abs((float) $fordDraft['totals']['netTotal'] - 21668.8) < 0.0001, 'Ford fixture total remains EUR 21,668.80');
check(array_column($fordPayload['project']['items'], 'model') === array_column($fordSpecs, 0), 'Ford fixture model order is unchanged');
$fordBroken = $fordPayload['project'];
$fordBroken['status'] = 'quoted';
$fordBroken['meta']['status'] = 'quoted';
foreach ($fordBroken['items'] as &$item) {
    $item['series'] = 'AXD/ATEX';
    $item['safetyWarning'] = 'ATEX: Zone 1 Gas / Zone 21 Dust';
    unset($item['seriesCode'], $item['seriesTitle'], $item['image']);
}
unset($item);
$protectedProject = static function(array $project): array {
    foreach ($project['items'] as &$item) {
        foreach (['series', 'seriesCode', 'seriesTitle', 'manufacturer', 'image', 'nominalAirflow', 'noise', 'safetyWarning'] as $field) {
            unset($item[$field]);
        }
    }
    unset($item);
    return $project;
};
$fordFixed = agent_project_with_catalog_presentation($fordBroken, $fordPayload['project']);
check(agent_payload_hash($protectedProject($fordFixed)) === agent_payload_hash($protectedProject($fordBroken)), 'Ford repair changes presentation fields only');
check(count(array_filter($fordFixed['items'], static fn(array $item): bool =>
    $item['series'] === 'Axial Duct Type Ex-proof Fan'
    && $item['seriesCode'] === 'AXD/ATEX'
    && $item['seriesTitle'] === 'Axial Duct Type Ex-proof Fan'
    && $item['image'] === 'assets/products/AXD-ATEX.webp'
    && $item['safetyWarning'] === ''
)) === 10, 'Ford repair restores descriptive titles and catalogue images without unverified ATEX text');
// Direct catalogue mode does not invent a duty point or bypass engineering gates.
$lookup = agent_catalog_lookup(['query' => 'AXW/ATEX 35-4M-0.18'], 'erman', $config);
check($lookup['exactMatches'] === 1 && isset($lookup['results'][0]['selectionToken']), 'exact eligible catalogue model returns a signed token');
$partial = agent_catalog_lookup(['query' => 'AXW/ATEX'], 'erman', $config);
check($partial['total'] > 1 && !isset($partial['results'][0]['selectionToken']), 'partial catalogue lookup cannot yield a token');
$blockedModel = array_values(array_filter($catalog['models'], static fn(array $m): bool => ($m['verification']['status'] ?? '') === 'needs_engineering_review'))[0];
$blockedLookup = agent_catalog_lookup(['query' => $blockedModel['id']], 'erman', $config);
check($blockedLookup['exactMatches'] === 1 && !isset($blockedLookup['results'][0]['selectionToken']), 'engineering-review model cannot yield a catalogue token');
$accessoryLookup = agent_catalog_lookup(['kind' => 'accessory', 'query' => 'cr5n'], 'erman', $config);
check($accessoryLookup['exactMatches'] === 1 && $accessoryLookup['results'][0]['compatibilityStatus'] === 'review-required', 'accessory lookup is catalogued but not compatibility approved');
$directRequest = ['project' => ['name' => 'Catalog mode test'], 'lines' => [[
    'selectionToken' => $lookup['results'][0]['selectionToken'], 'quantity' => 2,
    'accessories' => [['id' => $accessoryLookup['results'][0]['id'], 'quantity' => 3]],
]]];
$directDraft = agent_quote_draft($directRequest, 'erman', ['maximum_discount_percent' => 0], $config);
check($directDraft['lines'][0]['requiredDuty'] === null && $directDraft['lines'][0]['selectedDuty'] === null, 'catalogue draft contains no invented duty');
check(abs($directDraft['totals']['netTotal'] - (2 * $lookup['results'][0]['pricing']['listPrice'] + 3 * $accessoryLookup['results'][0]['listPrice'])) < 0.0001, 'fan and accessory totals use server catalog prices');
$directPayload = agent_project_from_draft($directDraft, 'erman', $config);
check($directDraft['preparedBy'] === 'Sofia (Vensis Yapay Zekâ Ajanı)' && $directPayload['project']['meta']['preparedBy'] === $directDraft['preparedBy'], 'chat preparer reaches the customer project');
$namedRequest = $directRequest;
$namedRequest['project']['preparedBy'] = 'Ali';
check(agent_quote_draft($namedRequest, 'erman', ['maximum_discount_percent' => 0], $config)['preparedBy'] === 'Ali', 'explicit preparer survives draft creation');
$di = $directPayload['project']['items'];
check(count($di) === 2 && $di[0]['mode'] === 'catalog' && $di[0]['required'] === null && $di[0]['selected'] === null, 'direct product maps to catalog mode');
check($di[1]['parentItemKey'] === $di[0]['itemKey'] && $di[1]['productType'] === 'accessory' && $di[1]['quantity'] === 3 && $di[1]['compatibilityStatus'] === 'review-required', 'accessory parent, quantity and review status survive normalization');
check(agent_payload_hash(agent_prepare_project_write(json_decode(json_encode($directPayload), true), 'erman', $config)['project']['items']) === agent_payload_hash($di), 'signed catalog and accessory draft survives JSON transport');
$tampered = $directPayload;
$tampered['project']['items'][1]['parentItemKey'] = 'another-line';
denied(fn() => agent_prepare_project_write($tampered, 'erman', $config), 403, 'accessory parent tampering');
denied(fn() => agent_quote_draft($directRequest, 'other_user', ['maximum_discount_percent' => 0], $config), 422, 'catalogue token identity binding');
$unknownAccessory = $directRequest;
$unknownAccessory['lines'][0]['accessories'][0]['id'] = 'not-a-catalog-accessory';
denied(fn() => agent_quote_draft($unknownAccessory, 'erman', ['maximum_discount_percent' => 0], $config), 422, 'unlisted accessory denied');
$decimalAccessory = $directRequest;
$decimalAccessory['lines'][0]['accessories'][0]['quantity'] = 1.5;
denied(fn() => agent_quote_draft($decimalAccessory, 'erman', ['maximum_discount_percent' => 0], $config), 422, 'fractional accessory quantity denied');
// Existing connector schema can request explicit catalogue mode without a duty point.
$compatRequest = ['airflowM3h' => 1, 'pressurePa' => 1, 'filters' => ['series' => ['catalog:fan:AXW/ATEX 35-4M-0.18']]];
$compat = agent_select($compatRequest, 'erman', $config);
check($compat['mode'] === 'read-only-catalog' && $compat['exactMatches'] === 1 && isset($compat['results'][0]['selectionToken']), 'existing selection connector exposes catalogue mode');
$compatToken = agent_verify_selection_token($compat['results'][0]['selectionToken'], 'erman', $config, agent_catalog());
check($compatToken['selectionMode'] === 'catalog' && $compatToken['required'] === null && $compatToken['selected'] === null, 'transport marker values never enter duty data');
$compatAccessory = agent_select(['airflowM3h'=>1,'pressurePa'=>1,'filters'=>['series'=>['catalog:accessory:cr5n']]], 'erman', $config);
check($compatAccessory['kind'] === 'accessory' && $compatAccessory['results'][0]['id'] === 'cr5n', 'existing connector exposes accessory lookup');
$badCompat = $compatRequest; $badCompat['pressurePa'] = 100;
denied(fn() => agent_select($badCompat, 'erman', $config), 422, 'catalog mode rejects actual duty parameters');
$badCompat = $compatRequest; $badCompat['filters']['series'][] = 'AXW/ATEX';
denied(fn() => agent_select($badCompat, 'erman', $config), 422, 'catalog mode rejects mixed technical filters');
$badCompat = $compatRequest; $badCompat['filters']['series'] = ['catalog:invalid:cr5n'];
denied(fn() => agent_select($badCompat, 'erman', $config), 422, 'invalid catalog mode rejected');
// Commercial discounts are opt-in, server-signed and subject to both ceilings.
$discountConfig = $config;
$discountConfig['maximum_discount_percent'] = 100;
$discountConfig['identities']['erman']['maximum_discount_percent'] = 100;
$discountRequest = $directRequest;
$discountRequest['project']['name'] = 'Discount regression test';
$discountRequest['lines'][0]['discountPercent'] = 20;
$discountRequest['globalDiscountPercent'] = 10;
$discountIdentity = $discountConfig['identities']['erman'];
$discountDraft = agent_quote_draft($discountRequest, 'erman', $discountIdentity, $discountConfig);
$expectedDiscountTotal = (2 * $lookup['results'][0]['pricing']['listPrice'] * 0.8 + 3 * $accessoryLookup['results'][0]['listPrice']) * 0.9;
check(abs($discountDraft['totals']['netTotal'] - $expectedDiscountTotal) < 0.0001, 'line and overall discounts compose correctly');
$discountPayload = agent_project_from_draft($discountDraft, 'erman', $discountConfig);
check((float) $discountPayload['project']['meta']['globalDiscount'] === 10.0 && (float) $discountPayload['project']['items'][0]['discountPercent'] === 28.0, 'discount fields are mapped without changing list price');
check($discountPayload['project']['items'][0]['price'] === $directPayload['project']['items'][0]['price'], 'original catalogue price preserved');
denied(fn()=>agent_quote_draft($discountRequest,'erman',['maximum_discount_percent'=>0],$discountConfig),403,'zero identity ceiling still enforced');
denied(fn()=>agent_prepare_project_write($discountPayload,'erman',$config),403,'discount disabled before write by server policy');
$unsigned = $discountPayload; unset($unsigned['quoteDraft'], $unsigned['quoteDraftSignature']);
denied(fn()=>agent_prepare_project_write($unsigned,'erman',$discountConfig),403,'unsigned discount blocked');
$modified = $discountPayload; $modified['project']['items'][0]['discountPercent']=30;
denied(fn()=>agent_prepare_project_write($modified,'erman',$discountConfig),403,'discount tampering blocked');
$lower = $discountConfig; $lower['maximum_discount_percent']=25;
denied(fn()=>agent_quote_draft($discountRequest,'erman',$discountIdentity,$lower),403,'combined discount cannot exceed ceiling');
$full = $discountRequest; $full['globalDiscountPercent']=100; $full['lines'][0]['discountPercent']=100;
$free = agent_quote_draft($full,'erman',$discountIdentity,$discountConfig);
check((float) $free['totals']['netTotal']===0.0,'100 percent discount supported');
$badRate = $full; $badRate['globalDiscountPercent']=101;
denied(fn()=>agent_quote_draft($badRate,'erman',$discountIdentity,$discountConfig),422,'above 100 percent rejected');
$da = approval($discountPayload,$discountConfig,'discount-create');
$dp = $da['approval']['payload'];
$ds = agent_store_project_write(agent_prepare_project_write($dp,'erman',$discountConfig),$dp,$da['approvalGrant'],'erman',$discountConfig);
$dr = agent_read_project(['requestId'=>$da['approval']['requestId']],'erman');
check($ds['stored']===true && abs($dr['quoteDraft']['totals']['netTotal']-$expectedDiscountTotal)<0.0001,'approved discounted quote stored and read back');

// Exercise the installed connector shape from catalog search through quote readback.
$mobile = agent_catalog_lookup(['query'=>'MOB/AXD 35-2T'], 'erman', $config);
check(in_array('MOB-AXD/ATEX 35-2T-0.75', array_column($mobile['results'], 'model'), true)
    && $mobile['exactMatches'] === 0 && !array_column($mobile['results'], 'selectionToken'), 'variant search suggests the mobile ATEX model without selecting it');
$appendLookup = agent_select(['airflowM3h'=>1, 'pressurePa'=>1, 'filters'=>['series'=>['catalog:append-fan:AXD 35-2T-0.37']]], 'erman', $config);
$appendRequest = $directRequest;
$appendRequest['lines'][0]['selectionToken'] = $appendLookup['results'][0]['selectionToken'];
$appendDraft = agent_quote_draft($appendRequest, 'erman', ['maximum_discount_percent'=>0], $config);
$base = $noted['project'];
$options = ['id'=>$base['id'], 'expectedUpdatedAt'=>$base['updatedAt']];
denied(fn()=>agent_project_from_draft($appendDraft, 'erman', $config), 422, 'append token cannot create a project');
$append = agent_project_from_draft($appendDraft, 'erman', $config, $options);
check(!isset($append['updateMode']), 'append payload fits installed save connector enum');
check($append['quoteDraft']['totals']['netTotal'] === $noted['quoteDraft']['totals']['netTotal'] + $appendDraft['totals']['netTotal'], 'append preview includes the existing quote total');
check($append['quoteDraft']['customer'] === $noted['quoteDraft']['customer'], 'append preserves quotation customer');
check($append['project']['meta'] === $base['meta'] && $append['project']['items'][0] === $base['items'][0], 'append preserves all prior project data');
check($append['project']['items'][2]['parentItemKey'] === $append['project']['items'][1]['itemKey'], 'added accessory points to the added fan');
$modified = $append; $modified['project']['items'][0]['quantity'] = 222;
denied(fn()=>agent_prepare_project_write($modified, 'erman', $config), 403, 'signed append protects existing items');
$approvedAppend = approval($append, $config, 'catalog-append');
$ready = agent_prepare_project_write($append, 'erman', $config);
$savedAppend = agent_store_project_write($ready, $append, $approvedAppend['approvalGrant'], 'erman', $config);
$readAppend = agent_read_project(['projectId'=>$base['id']], 'erman');
check($readAppend['project']['items'] === $savedAppend['project']['items'] && count($readAppend['project']['items']) === 3, 'approved append round trips all lines');
check(agent_payload_hash($readAppend['quoteDraft']) === agent_payload_hash($append['quoteDraft']), 'complete quotation round trips');
denied(fn()=>agent_store_project_write($ready, $append, $approvedAppend['approvalGrant'], 'erman', $config), 409, 'retry cannot append twice');
denied(fn()=>agent_project_from_draft($appendDraft, 'erman', $config, $options), 409, 'stale append preview fails');
$options['expectedUpdatedAt'] = $readAppend['project']['updatedAt'];
$options['updateMode'] = 'append-catalog';
$again = agent_project_from_draft($directDraft, 'erman', $config, $options);
check(count(array_unique(array_column($again['project']['items'], 'itemKey'))) === 5, 'later append of the same model has unique item keys');
$concurrent = approval($again, $config, 'catalog-concurrent');
$concurrentPrepared = agent_prepare_project_write($again, 'erman', $config);
project_store_mutate(static function(array &$state) use ($base): array {
    $state['projects'][$base['id']]['items'][0]['description'] = 'Edit in another session';
    return [];
});
denied(fn()=>agent_store_project_write($concurrentPrepared, $again, $concurrent['approvalGrant'], 'erman', $config), 409, 'concurrent edit checked under the project lock even for identical timestamps');
check(agent_approval_status(['requestId'=>$concurrent['approval']['requestId']], 'erman', ['approval:request'], $config)['approval']['status'] === 'approved', 'append conflict does not consume approval');
check($again['quoteDraft']['lines'][1] === $readAppend['quoteDraft']['lines'][1], 'second append preserves prior catalog line details');

// Same quantities and prices as the LINEO workspace example. The browser
// calculates each stored item's net amount from its own rate, exactly once.
$lineo = [];
foreach ([['17161', 'LINEO 125 QUIET', 1, 'c15'], ['17162', 'LINEO 150 QUIET', 2, 'c15'], ['17165', 'LINEO 250 QUIET', 3, 'c25']] as [$code,$model,$qty,$accessory]) {
    $lookup = agent_catalog_lookup(['query'=>"VORTICE-LINEO|$code|$model|control:max"], 'erman', $discountConfig);
    $lineo[] = ['selectionToken'=>$lookup['results'][0]['selectionToken'], 'quantity'=>$qty, 'accessories'=>[['id'=>$accessory, 'quantity'=>$qty]]];
}
foreach ([true,false] as $includeAccessories) {
    $request = ['lines'=>$lineo, 'globalDiscountPercent'=>$includeAccessories ? 30 : 0];
    if (!$includeAccessories) {
        foreach ($request['lines'] as &$fan) { $fan['discountPercent'] = 30; }
        unset($fan);
    }
    $draft = agent_quote_draft($request,'erman',$discountIdentity,$discountConfig);
    $payload = agent_project_from_draft($draft,'erman',$discountConfig);
    $workspaceNet = array_sum(array_map(static fn(array $row): float =>
        $row['price'] * $row['quantity'] * (1 - $row['discountPercent'] / 100), $payload['project']['items']));
    $expected = $includeAccessories ? 2590 : 2706.10;
    check(abs($draft['totals']['netTotal'] - $expected) < 0.00001 && abs($workspaceNet - $expected) < 0.00001, 'LINEO quote and workspace totals agree');
}
$appendDiscounted = agent_project_from_draft($draft,'erman',$discountConfig,[
    'id'=>$dr['project']['id'], 'expectedUpdatedAt'=>$dr['project']['updatedAt'], 'updateMode'=>'append-catalog'
]);
check(abs($appendDiscounted['quoteDraft']['totals']['netTotal'] - ($expectedDiscountTotal + $expected)) < 0.00001, 'append preserves the discounted base total');
check(agent_prepare_project_write($appendDiscounted,'erman',$discountConfig)['project']['items'][0] === $dr['project']['items'][0], 'append keeps stored commercial terms');
$before = agent_read_project(['projectId'=>$dr['project']['id']], 'erman');
$convert = ['operation'=>'update','convertToQuotation'=>true,'project'=>['id'=>$before['project']['id'],'status'=>'quoted'],
    'expectedUpdatedAt'=>$before['project']['updatedAt']];
denied(fn()=>agent_prepare_project_write($convert, 'other', $discountConfig),404,'conversion requires project visibility');
$extra = $convert; $extra['project']['items'] = [];
denied(fn()=>agent_prepare_project_write($extra,'erman',$discountConfig),422,'conversion rejects line edits');
$stale = $convert; $stale['expectedUpdatedAt'] = '2024-01-01T00:00:00.000Z';
denied(fn()=>agent_prepare_project_write($stale,'erman',$discountConfig),409,'conversion rejects stale version');
$approved = approval($convert,$discountConfig,'convert-project');
$exact = $approved['approval']['payload'];
$converted = agent_store_project_write(agent_prepare_project_write($exact,'erman',$discountConfig),$exact,$approved['approvalGrant'],'erman',$discountConfig);
$after = agent_read_project(['requestId'=>$converted['approvalRequestId']], 'erman');
check($after['project']['status']==='quoted' && preg_match('/^VNS-[0-9]{6}-[0-9]{6}(-[0-9]+)?$/',$after['project']['meta']['lastQuotationNumber'])===1,'project receives a persistent Suite number');
check($before['project']['items']===$after['project']['items'] && $before['quoteDraft']===$after['quoteDraft'],'conversion preserves all stored items and commercial data');
denied(fn()=>agent_prepare_project_write($exact,'erman',$discountConfig),409,'repeat conversion cannot issue a second number');

// Independently priced project-only line: exact preview, existing catalog
// pricing, compatibility input, and tamper/approval protections.
$manual = ['manual'=>['model'=>'OTMS – Otopark Otomasyon Panosu','unitPrice'=>13092,'currency'=>'EUR','orderCode'=>'OTMS'],
    'quantity'=>1,'discountPercent'=>0,'description'=>'Pano ve devreye alma'];
$req = ['project'=>['name'=>'Manual line test'],'lines'=>[$manual]];
$m = agent_quote_draft($req,'erman',$discountIdentity,$discountConfig);
$mp = agent_project_from_draft($m,'erman',$discountConfig);
$mi = $mp['project']['items'][0];
check($m['approvalRequired'] && $m['totals']['netTotal'] === 13092.0, 'manual exact net amount and approval');
check($m['lines'][0]['type']==='manual' && $mi['mode']==='custom' && $mi['productType']==='electrical', 'manual line is independent custom non-fan');
check(str_starts_with($mi['productKey'],'cpp_') && !isset($mi['parentItemKey']) && !isset($mi['required']), 'project-only key and no fake fan duty');
check($mi['description']===$manual['description'] && $mi['orderCode']==='OTMS' && $mi['price']==13092 && $mi['discountPercent']==0, 'manual description, price and discount preserved');
check(agent_prepare_project_write(json_decode(json_encode($mp),true),'erman',$discountConfig)['project']['items'][0] == $mi, 'manual signed proof survives JSON and matches');
$bad=$mp; $bad['project']['items'][0]['price']=1;
denied(fn()=>agent_prepare_project_write($bad,'erman',$discountConfig),403,'manual price tampering blocked');
$bad=$mp; unset($bad['quoteDraft'],$bad['quoteDraftSignature']);
denied(fn()=>agent_prepare_project_write($bad,'erman',$discountConfig),403,'unsigned manual write blocked');
$compatManual=$manual; unset($compatManual['manual']); $compatManual['selectionToken']='manual-line:'.json_encode($manual['manual']);
$compatReq=$req; $compatReq['lines']=[$compatManual];
check(agent_quote_draft($compatReq,'erman',$discountIdentity,$discountConfig)['draftId']===$m['draftId'], 'compatible connector descriptor produces same draft');
$known=agent_catalog_lookup(['query'=>'AXW/ATEX 35-4M-0.18'],'erman',$discountConfig)['results'][0];
$mixed=$req; $mixed['lines']=[['selectionToken'=>$known['selectionToken'],'quantity'=>1],$manual];
$md=agent_quote_draft($mixed,'erman',$discountIdentity,$discountConfig);
$mixp=agent_project_from_draft($md,'erman',$discountConfig);
check(count($mixp['project']['items'])===2 && $mixp['project']['items'][0]['price']==1244.8 && $mixp['project']['items'][1]['mode']==='custom', 'catalog pricing preserved and manual item last');
check(abs($md['totals']['netTotal']-14336.8)<0.00001,'mixed draft total');
$bad=$req; $bad['lines'][0]['manual']['model']=$known['model'];
denied(fn()=>agent_quote_draft($bad,'erman',$discountIdentity,$discountConfig),422,'catalog model manual price override blocked');
$bad=$req; $bad['lines'][0]['manual']['unitPrice']=-100;
denied(fn()=>agent_quote_draft($bad,'erman',$discountIdentity,$discountConfig),422,'negative manual price blocked');
$bad=$req; $bad['lines'][0]['quantity']=1.5;
denied(fn()=>agent_quote_draft($bad,'erman',$discountIdentity,$discountConfig),422,'fractional quantity blocked');
$bad=$req; $bad['lines'][0]['accessories']=[['id'=>'x']];
denied(fn()=>agent_quote_draft($bad,'erman',$discountIdentity,$discountConfig),422,'manual linked accessories blocked');
$bad=$req; $bad['lines'][0]['discountPercent']=30;
denied(fn()=>agent_quote_draft($bad,'erman',['maximum_discount_percent'=>0],$discountConfig),403,'manual discount ceiling enforced');
$appendReq=$req; $appendReq['lines'][0]['manual']['appendToProject']=true;
$appendManual=agent_quote_draft($appendReq,'erman',$discountIdentity,$discountConfig);
$appendPayload=agent_project_from_draft($appendManual,'erman',$discountConfig,[
    'id'=>$after['project']['id'],'expectedUpdatedAt'=>$after['project']['updatedAt']
]);
check($appendPayload['quoteDraft']['catalogAppend']['addedItemCount']===1 && count($appendPayload['project']['items'])===count($after['project']['items'])+1,'manual-only append preview');
check(agent_prepare_project_write($appendPayload,'erman',$discountConfig)['project']['items'][0]===$after['project']['items'][0],'manual append preserves existing lines');
check(count(project_store_read()['projects'])===2, 'manual draft tests created no additional projects');

// Project-specific quotation notes are signed, normalized and stored on the
// project; previously signed drafts without the feature marker remain valid.
$noteReq=$req; $noteReq['notes']="CFD analizi sonucunda nihai yerleşim belirlenecektir.\nŞaft tel kafesleri hariçtir.";
$noteDraft=agent_quote_draft($noteReq,'erman',$discountIdentity,$discountConfig);
$notePayload=agent_project_from_draft($noteDraft,'erman',$discountConfig);
check($notePayload['project']['meta']['quotationNote']===$noteReq['notes'],'project note is mapped with line breaks');
check(agent_prepare_project_write(json_decode(json_encode($notePayload),true),'erman',$discountConfig)['project']['meta']['quotationNote']===$noteReq['notes'],'signed note survives JSON and normalization');
$bad=$notePayload; $bad['project']['meta']['quotationNote']='changed';
denied(fn()=>agent_prepare_project_write($bad,'erman',$discountConfig),403,'tampered project note blocked');
$legacyNote=$noteDraft; unset($legacyNote['projectQuotationNote']);
check(!isset(agent_project_from_draft($legacyNote,'erman',$discountConfig)['project']['meta']['quotationNote']),'backward compatibility for previous signed drafts');
$noteAppend=$appendReq; $noteAppend['notes']=$noteReq['notes'];
$noteAddition=agent_quote_draft($noteAppend,'erman',$discountIdentity,$discountConfig);
$noteUpdate=agent_project_from_draft($noteAddition,'erman',$discountConfig,[
    'id'=>$after['project']['id'],'expectedUpdatedAt'=>$after['project']['updatedAt']]);
check(agent_prepare_project_write($noteUpdate,'erman',$discountConfig)['project']['meta']['quotationNote']===$noteReq['notes'],'explicit append note is bound to signed project');

$independent = $directRequest;
$independent['lines'][0]['discountPercent'] = 30;
$independent['lines'][0]['accessories'][0]['discountPercent'] = 40;
$independentDraft=agent_quote_draft($independent,'erman',$discountIdentity,$discountConfig);
$independentPayload=agent_project_from_draft($independentDraft,'erman',$discountConfig);
$independentItems=$independentPayload['project']['items'];
check((float)$independentItems[0]['discountPercent']===30.0 && (float)$independentItems[1]['discountPercent']===40.0,'independent accessory discount and fan discount');
check($independentItems[1]['price']==$accessoryLookup['results'][0]['listPrice'],'accessory keeps server catalog price');
$compatIndependent=$independent;
unset($compatIndependent['lines'][0]['accessories'][0]['discountPercent']);
$compatIndependent['lines'][0]['accessories'][0]['id']='discount:40:'.$independent['lines'][0]['accessories'][0]['id'];
check(agent_quote_draft($compatIndependent,'erman',$discountIdentity,$discountConfig)['draftId']===$independentDraft['draftId'],'explicit compatibility descriptor matches native discount');
$bad=$independentPayload; $bad['project']['items'][1]['discountPercent']=99;
denied(fn()=>agent_prepare_project_write($bad,'erman',$discountConfig),403,'accessory discount tamper blocked');
$bad=$independent; $bad['lines'][0]['accessories'][0]['discountPercent']=101;
denied(fn()=>agent_quote_draft($bad,'erman',$discountIdentity,$discountConfig),422,'invalid accessory discount blocked');
denied(fn()=>agent_quote_draft($independent,'erman',['maximum_discount_percent'=>35],$discountConfig),403,'independent accessory ceiling enforced');
$combined=$independent; $combined['globalDiscountPercent']=10;
$combinedDraft=agent_quote_draft($combined,'erman',$discountIdentity,$discountConfig);
check(abs($combinedDraft['lines'][0]['accessories'][0]['discountPercent']-46)<0.0001,'accessory and overall rates compound');
echo json_encode(['passed'=>$checks,'projects'=>count(project_store_read()['projects']),'drafts'=>count(project_store_read()['agentDrafts'])]), PHP_EOL;
