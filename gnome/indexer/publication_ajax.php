<?php

$SECURITY->isLoggedIn();

use gnome\classes\model\PublicationIndex;
use gnome\classes\model\PublicationIndexClone;
use gnome\classes\model\PublicationIndexCache;
use gnome\classes\model\Publication;
use gnome\classes\model\Indices;
use gnome\classes\model\Keyword;
use gnome\classes\service\PublicationIndexCloneService;

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

// Enable after all legacy callers send the CSRF token.
// Clone mutations always require the token.
const ENFORCE_LEGACY_CSRF = false;

/* Response and validation helpers */

function jsonResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit();
}

function requirePositiveId($value, string $name): int
{
    if (!is_int($value) && !is_string($value)) {
        throw new InvalidArgumentException("Invalid {$name}.");
    }

    $id = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]);

    if ($id === false) {
        throw new InvalidArgumentException("Invalid {$name}.");
    }

    return $id;
}

function requireIdArray($values, string $name): array
{
    if (!is_array($values) || $values === []) {
        throw new InvalidArgumentException("No {$name} were selected.");
    }

    return array_values(array_unique(array_map(
        static fn($value) => requirePositiveId($value, $name),
        $values
    )));
}

function requireMappingRevision($value): int
{
    if (!is_int($value) && !is_string($value)) {
        throw new InvalidArgumentException('Missing or invalid mapping revision.');
    }

    $revision = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0]
    ]);

    if ($revision === false) {
        throw new InvalidArgumentException('Invalid mapping revision.');
    }

    return $revision;
}

function requireCsrfToken(): void
{
    $expectedToken = $_SESSION['indexer_csrf_token'] ?? '';
    $providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if (
        !is_string($expectedToken) ||
        !is_string($providedToken) ||
        $expectedToken === '' ||
        $providedToken === '' ||
        !hash_equals($expectedToken, $providedToken)
    ) {
        throw new DomainException('Invalid security token.');
    }
}

function requireIndexWriteAccess(
    int $indicesId,
    callable $canWriteIndex
): void {
    if (!$canWriteIndex($indicesId)) {
        throw new DomainException('You do not have permission to modify this index.');
    }
}

function requirePublicationIndexAccess(
    PublicationIndex $PublicationIndex,
    int $publicationIndexId,
    callable $canWriteIndex
): array {
    $record = $PublicationIndex->getPublicationIndexById($publicationIndexId);

    if ($record === null) {
        throw new OutOfBoundsException('Publication index not found.');
    }

    requireIndexWriteAccess((int) $record['indices_id'], $canWriteIndex);

    return $record;
}

/* Mapping and clone helpers */

function runMappingMutation(
    PublicationIndex $PublicationIndex,
    int $publicationIndexId,
    int $expectedRevision,
    callable $callback
): array {
    return $PublicationIndex->transaction(
        function () use (
            $PublicationIndex,
            $publicationIndexId,
            $expectedRevision,
            $callback
        ) {
            $record = $PublicationIndex->assertMappingRevision(
                $publicationIndexId,
                $expectedRevision
            );

            $result = $callback($record);

            // Read the editor's new revision while its row is still locked.
            return [
                'result' => $result,
                'mapping_revision' => (string) $PublicationIndex->getMappingRevision(
                    $publicationIndexId
                )
            ];
        },
        true
    );
}

function getCloneSyncInformation(
    PublicationIndex $PublicationIndex,
    PublicationIndexClone $PublicationIndexClone,
    int $sourceId,
    callable $canWriteIndex
): array {
    $clones = array_values(array_filter(
        $PublicationIndexClone->getClonesBySource($sourceId),
        static fn(array $clone): bool => $canWriteIndex((int) $clone['indices_id'])
    ));

    $outOfSyncClones = array_values(array_filter(
        $clones,
        static fn(array $clone): bool => $clone['sync_status'] === 'out_of_sync'
    ));

    return [
        'publication_index_id' => $sourceId,
        'mapping_revision' => (string) $PublicationIndex->getMappingRevision($sourceId),
        'requires_clone_sync' => $outOfSyncClones !== [],
        'out_of_sync_count' => count($outOfSyncClones),
        'clones' => $clones,
        'out_of_sync_clones' => $outOfSyncClones
    ];
}

function preparePublicationSave(
    PublicationIndex $PublicationIndex,
    int $indicesId,
    string $publicationId,
    $publicationIndexId,
    $expectedRevision,
    string $publicationStatus
): int {
    if (!$PublicationIndex->dbc->inTransaction()) {
        throw new RuntimeException('Publication save requires an active transaction.');
    }

    if ($publicationIndexId !== null && $publicationIndexId !== '') {
        $recordId = requirePositiveId($publicationIndexId, 'publication_index_id');

        $record = $PublicationIndex->assertMappingRevision(
            $recordId,
            requireMappingRevision($expectedRevision)
        );

        if (
            (int) $record['indices_id'] !== $indicesId ||
            $record['publication_id'] !== $publicationId
        ) {
            throw new InvalidArgumentException('Publication index does not match the request.');
        }

        return $recordId;
    }

    if ($expectedRevision !== null) {
        throw new InvalidArgumentException('Invalid revision for a new publication index.');
    }

    // A plain INSERT rejects a concurrent initialization rather than overwriting it.
    $sql = "
        INSERT INTO publication_index (
            indices_id,
            publication_id,
            publication_index_status
        ) VALUES (
            :indices_id,
            :publication_id,
            :publication_index_status
        )
    ";

    try {
        $stmt = $PublicationIndex->dbc->prepare($sql);
        $stmt->execute([
            ':indices_id' => $indicesId,
            ':publication_id' => $publicationId,
            ':publication_index_status' => $publicationStatus
        ]);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
            throw new RuntimeException(
                'This publication index was initialized by another user. Reload the editor.',
                409
            );
        }
        throw $exception;
    }

    return (int) $PublicationIndex->dbc->lastInsertId();
}

/* Keyword meta and optional answer validation */

function validateKeywordMeta(
    PDO $connection,
    array $publicationIndex,
    int $keywordId,
    int $metaId,
    bool $adding
): void {
    $sql = "
        SELECT 1
        FROM indices_keyword_meta
        WHERE indices_keyword_meta_id = :meta_id
          AND indices_id = :indices_id
    ";

    if ($adding) {
        $sql .= ' AND is_deleted = 0';
    }

    $stmt = $connection->prepare($sql);
    $stmt->execute([
        ':meta_id' => $metaId,
        ':indices_id' => $publicationIndex['indices_id']
    ]);

    $exists = $stmt->fetchColumn() !== false;
    $stmt->closeCursor();

    if (!$exists) {
        throw new InvalidArgumentException('Invalid meta for this index.');
    }

    if (!$adding) {
        return;
    }

    // Only explicitly assigned or master keywords can receive a meta.
    $sql = "
        SELECT 1
        FROM publication_indices_keyword_meta_link
        WHERE publication_index_id = :publication_index_id
          AND publication_keyword_id = :keyword_id
          AND indices_keyword_meta_id = 0

        UNION ALL

        SELECT 1
        FROM indices_master_list_keyword_link
        WHERE indices_id = :indices_id
          AND publication_keyword_id = :master_keyword_id
        LIMIT 1
    ";

    $stmt = $connection->prepare($sql);
    $stmt->execute([
        ':publication_index_id' => $publicationIndex['publication_index_id'],
        ':keyword_id' => $keywordId,
        ':indices_id' => $publicationIndex['indices_id'],
        ':master_keyword_id' => $keywordId
    ]);

    $exists = $stmt->fetchColumn() !== false;
    $stmt->closeCursor();

    if (!$exists) {
        throw new InvalidArgumentException(
            'Keyword is not assigned to this publication or index.'
        );
    }
}

function validateOptionalAnswers(
    PDO $connection,
    int $indicesId,
    string $publicationId,
    $optionalFieldsArr
): string {
    if ($optionalFieldsArr === '' || $optionalFieldsArr === null) {
        return '[]';
    }

    if (!is_array($optionalFieldsArr) && !is_string($optionalFieldsArr)) {
        throw new InvalidArgumentException('Invalid optional field answers.');
    }

    $fields = is_array($optionalFieldsArr)
        ? $optionalFieldsArr
        : json_decode($optionalFieldsArr, true, 512, JSON_THROW_ON_ERROR);

    if (!is_array($fields) || !array_is_list($fields)) {
        throw new InvalidArgumentException('Invalid optional field answers.');
    }

    if ($fields === []) {
        return '[]';
    }

    $sql = "
        SELECT 1
        FROM indices_optional_field
        WHERE indices_optional_field_id = :field_id
          AND indices_id = :indices_id
          AND is_deleted = 0
        LIMIT 1
    ";

    $stmt = $connection->prepare($sql);
    $validated = [];

    foreach ($fields as $field) {
        if (!is_array($field)) {
            throw new InvalidArgumentException('Invalid optional field data.');
        }

        $fieldId = requirePositiveId(
            $field['indices_optional_field_id'] ?? null,
            'indices_optional_field_id'
        );
        $value = $field['optional_field_value'] ?? null;

        if (!in_array($value, [0, 1, '0', '1'], true)) {
            throw new InvalidArgumentException('Invalid optional field answer.');
        }

        $stmt->execute([
            ':field_id' => $fieldId,
            ':indices_id' => $indicesId
        ]);

        $exists = $stmt->fetchColumn() !== false;
        $stmt->closeCursor();

        if (!$exists) {
            throw new InvalidArgumentException(
                'Optional field does not belong to this index or is deleted.'
            );
        }

        $validated[$fieldId] = [
            'publication_id' => $publicationId,
            'indices_optional_field_id' => $fieldId,
            'optional_field_value' => (int) $value
        ];
    }

    return json_encode(array_values($validated), JSON_THROW_ON_ERROR);
}

/* Request handling */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    jsonResponse(['success' => 0, 'message' => 'Request method not allowed.'], 405);
}

try {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $input = stripos($contentType, 'application/json') !== false
        ? json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR)
        : $_POST;

    if (!is_array($input)) {
        throw new InvalidArgumentException('Invalid request data.');
    }

    $action = $input['action'] ?? null;

    if (!is_string($action) || $action === '') {
        throw new InvalidArgumentException('Missing AJAX action.');
    }

    $protectedCloneActions = [
        'createClones',
        'syncClones',
        'detachClone',
        'deleteClone',
        'applyCloneChanges'
    ];

    if (ENFORCE_LEGACY_CSRF || in_array($action, $protectedCloneActions, true)) {
        requireCsrfToken();
    }

    $lang = lang();
    $PublicationIndex = new PublicationIndex();
    $connection = $PublicationIndex->dbc;
    $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $Publication = new Publication();
    $Indices = new Indices();
    $Keyword = new Keyword($connection);
    $PubIndexCache = new PublicationIndexCache($connection);
    $PublicationIndexClone = new PublicationIndexClone($connection);

    $canWriteIndex = static function (int $indicesId) use ($Indices): bool {
        if (empty($_SESSION['username'])) {
            return false;
        }

        return (bool) hasAccessWith(
            $Indices->canUserAccess($indicesId, $_SESSION['username']),
            ['can_write', 'can_admin', 'is_owner', 'admin', 'super_admin']
        );
    };

    $CloneService = new PublicationIndexCloneService($connection, $canWriteIndex);

    $indices_id = $input['indices_id'] ?? null;
    $publication_id = $input['publication_id'] ?? null;
    $publicationIndexId = $input['publication_index_id'] ?? null;
    $publicationKeywordId = $input['publication_keyword_id'] ?? null;
    $indicesKeywordMetaId = $input['indices_keyword_meta_id'] ?? null;
    $newKeyWord = $input['newKeyWord'] ?? '';
    $tracks = $input['tracks'] ?? null;
    $summary = $input['summary'] ?? null;
    $notes = $input['notes'] ?? null;
    $publicationStatus = $input['publicationStatus'] ?? null;
    $optionalFieldsArr = $input['optionalFieldsArr'] ?? '';
    $keywordId = $input['keyword_id'] ?? null;
    $destinationIndexIds = $input['destination_indices_ids'] ?? [];
    $sourceId = $input['source_publication_index_id'] ?? null;
    $cloneId = $input['cloned_publication_index_id'] ?? null;
    $cloneIds = $input['cloned_publication_index_ids'] ?? [];
    $expectedMappingRevision = $input['expected_mapping_revision'] ?? null;

    $getSyncInfo = static fn(int $id): array => getCloneSyncInformation(
        $PublicationIndex,
        $PublicationIndexClone,
        $id,
        $canWriteIndex
    );

    /* ADD KEYWORD */

    if ($action === 'addKeyword') {
        $publicationIndexId = requirePositiveId($publicationIndexId, 'publication_index_id');
        requirePublicationIndexAccess($PublicationIndex, $publicationIndexId, $canWriteIndex);

        if (!is_string($newKeyWord)) {
            throw new InvalidArgumentException('Invalid keyword input.');
        }

        $mutation = runMappingMutation(
            $PublicationIndex,
            $publicationIndexId,
            requireMappingRevision($expectedMappingRevision),
            function () use ($PublicationIndex, $Keyword, $publicationIndexId, $newKeyWord) {
                $keywords = $Keyword->checkKeywords(explode(',', $newKeyWord));
                $rtnArr = [];
                $seenIds = [];

                foreach ($keywords as $keyword) {
                    $keywordIds = $PublicationIndex->linkSaveKeywords($publicationIndexId, $keyword);

                    if ($keywordIds === []) {
                        throw new RuntimeException('Unable to save keyword.');
                    }

                    foreach ($keywordIds as $id) {
                        if (isset($seenIds[$id])) {
                            continue;
                        }

                        $seenIds[$id] = true;
                        $rtnArr[] = [
                            'id' => (string) $id,
                            'value' => $keyword,
                            'metas' => []
                        ];
                    }
                }

                return $rtnArr;
            }
        );

        jsonResponse([
            'success' => 1,
            'publication_index_id' => $publicationIndexId,
            'keywords' => $mutation['result'],
            'mapping_revision' => $mutation['mapping_revision'],
            'clone_sync' => $getSyncInfo($publicationIndexId)
        ]);
    }

    /* REMOVE KEYWORD */ elseif ($action === 'removeKeyword') {
        $publicationIndexId = requirePositiveId($publicationIndexId, 'publication_index_id');
        $keywordId = requirePositiveId($keywordId, 'keyword_id');
        requirePublicationIndexAccess($PublicationIndex, $publicationIndexId, $canWriteIndex);

        $mutation = runMappingMutation(
            $PublicationIndex,
            $publicationIndexId,
            requireMappingRevision($expectedMappingRevision),
            static fn() => $PublicationIndex->unlinkKeywordAndMeta($publicationIndexId, $keywordId)
        );

        jsonResponse([
            'success' => 1,
            'keyword_id' => $keywordId,
            'deleted_count' => $mutation['result'],
            'mapping_revision' => $mutation['mapping_revision'],
            'clone_sync' => $getSyncInfo($publicationIndexId)
        ]);
    }

    /* ADD OR REMOVE KEYWORD META */ elseif ($action === 'addKeywordMeta' || $action === 'removeKeywordMeta') {
        $publicationIndexId = requirePositiveId($publicationIndexId, 'publication_index_id');
        $publicationKeywordId = requirePositiveId($publicationKeywordId, 'publication_keyword_id');
        $indicesKeywordMetaId = requirePositiveId($indicesKeywordMetaId, 'indices_keyword_meta_id');
        requirePublicationIndexAccess($PublicationIndex, $publicationIndexId, $canWriteIndex);

        $adding = $action === 'addKeywordMeta';

        runMappingMutation(
            $PublicationIndex,
            $publicationIndexId,
            requireMappingRevision($expectedMappingRevision),
            function (array $record) use (
                $PublicationIndex,
                $connection,
                $publicationIndexId,
                $publicationKeywordId,
                $indicesKeywordMetaId,
                $adding
            ) {
                validateKeywordMeta(
                    $connection,
                    $record,
                    $publicationKeywordId,
                    $indicesKeywordMetaId,
                    $adding
                );

                if ($adding) {
                    $PublicationIndex->addKeywordMeta(
                        $publicationIndexId,
                        $publicationKeywordId,
                        $indicesKeywordMetaId
                    );
                } else {
                    $PublicationIndex->removeKeywordMeta(
                        $publicationIndexId,
                        $publicationKeywordId,
                        $indicesKeywordMetaId
                    );
                }
            }
        );

        jsonResponse([
            'success' => 1,
            'action' => $adding ? 'addMeta' : 'removeMeta',
            'keyword_id' => (string) $publicationKeywordId,
            'meta_id' => (string) $indicesKeywordMetaId
        ]);
    }

    /* ADD PUBLICATION */ elseif ($action === 'addPublication') {
        [$id, $pub_type] = $Publication->addPublication();

        jsonResponse([
            'success' => 1,
            'publication_id' => (string) $id,
            'pub_type' => (string) $pub_type
        ]);
    }

    /* UPDATE OR INITIALIZE PUBLICATION INDEX */ elseif ($action === 'update-publication') {
        $indices_id = requirePositiveId($indices_id, 'indices_id');

        if (!is_string($publication_id) || trim($publication_id) === '' || strlen($publication_id) > 100) {
            throw new InvalidArgumentException('Invalid publication ID.');
        }
        if (!is_string($tracks)) {
            throw new InvalidArgumentException('Missing or invalid publication tracks.');
        }
        if (!is_string($publicationStatus) || trim($publicationStatus) === '') {
            throw new InvalidArgumentException('Invalid publication status.');
        }
        if ($notes !== null && !is_string($notes)) {
            throw new InvalidArgumentException('Invalid publication notes.');
        }
        if ($summary !== null && !is_string($summary)) {
            throw new InvalidArgumentException('Invalid publication summary.');
        }
        if (
            !array_key_exists('publication_index_id', $input) ||
            !array_key_exists('expected_mapping_revision', $input)
        ) {
            throw new InvalidArgumentException('Missing publication revision information.');
        }

        requireIndexWriteAccess($indices_id, $canWriteIndex);
        $tracks = fnSortUniqueTracks($tracks);

        $result = $PublicationIndex->transaction(
            function () use (
                $PublicationIndex,
                $PubIndexCache,
                $connection,
                $indices_id,
                $publication_id,
                $publicationIndexId,
                $expectedMappingRevision,
                $publicationStatus,
                $notes,
                $tracks,
                $summary,
                $optionalFieldsArr
            ) {
                $recordId = preparePublicationSave(
                    $PublicationIndex,
                    $indices_id,
                    $publication_id,
                    $publicationIndexId,
                    $expectedMappingRevision,
                    $publicationStatus
                );

                $validatedAnswers = validateOptionalAnswers(
                    $connection,
                    $indices_id,
                    $publication_id,
                    $optionalFieldsArr
                );

                $savedId = (int) $PublicationIndex->saveIndexPublication(
                    $indices_id,
                    $publication_id,
                    $publicationStatus,
                    $notes,
                    $tracks,
                    $summary
                );

                if ($savedId !== $recordId) {
                    throw new RuntimeException('Unexpected publication-index record.');
                }

                $PublicationIndex->saveOptionalQuestionsAnswers($validatedAnswers);
                $PubIndexCache->savePublicationIndexCache($indices_id, $publication_id);

                $record = $PublicationIndex->lockPublicationIndexForUpdate($recordId);

                return [
                    'publication_index_id' => $recordId,
                    'tracks' => $record['tracks'] ?? '',
                    'mapping_revision' => (string) $record['mapping_revision']
                ];
            },
            true
        );

        jsonResponse([
            'success' => 1,
            'publication_index_id' => $result['publication_index_id'],
            'tracks' => $result['tracks'],
            'mapping_revision' => $result['mapping_revision'],
            'clone_sync' => $getSyncInfo($result['publication_index_id'])
        ]);
    }

    /* GET CLONES */ elseif ($action === 'getClones') {
        $sourceId = requirePositiveId($sourceId, 'source_publication_index_id');
        requirePublicationIndexAccess($PublicationIndex, $sourceId, $canWriteIndex);

        jsonResponse([
            'success' => 1,
            'clone_sync' => $getSyncInfo($sourceId)
        ]);
    }

    /* GET CLONE STATUS */ elseif ($action === 'getCloneStatus') {
        $publicationIndexId = requirePositiveId($publicationIndexId, 'publication_index_id');
        requirePublicationIndexAccess($PublicationIndex, $publicationIndexId, $canWriteIndex);

        $relationship = $PublicationIndexClone->getCloneRelationship($publicationIndexId);
        $isAttached = $relationship !== null && $relationship['sync_status'] !== 'detached';
        $visibleRelationship = $relationship;

        if ($relationship !== null) {
            $source = $PublicationIndex->getPublicationIndexById(
                (int) $relationship['source_publication_index_id']
            );

            if (!$source || !$canWriteIndex((int) $source['indices_id'])) {
                $visibleRelationship = [
                    'sync_status' => $relationship['sync_status']
                ];
            } else {
                $visibleRelationship['source_indices_id'] =
                    (int) $source['indices_id'];

                $visibleRelationship['source_publication_id'] =
                    (string) $source['publication_id'];
            }
        }

        jsonResponse([
            'success' => 1,
            'is_clone' => $relationship !== null,
            'is_attached_clone' => $isAttached,
            'mapping_editable' => !$isAttached,
            'relationship' => $visibleRelationship,
            'clone_sync' => $getSyncInfo($publicationIndexId)
        ]);
    }

    /* CREATE CLONES */ elseif ($action === 'createClones') {
        $sourceId = requirePositiveId($sourceId, 'source_publication_index_id');
        $destinationIndexIds = requireIdArray($destinationIndexIds, 'destination indices');
        requirePublicationIndexAccess($PublicationIndex, $sourceId, $canWriteIndex);

        foreach ($destinationIndexIds as $indicesId) {
            requireIndexWriteAccess($indicesId, $canWriteIndex);
        }

        $result = $CloneService->createClones(
            $sourceId,
            $destinationIndexIds,
            requireMappingRevision($expectedMappingRevision)
        );

        $result['clone_sync'] = $getSyncInfo($sourceId);
        jsonResponse($result);
    }

    /* SYNCHRONIZE CLONES */ elseif ($action === 'syncClones') {
        $sourceId = requirePositiveId($sourceId, 'source_publication_index_id');
        $cloneIds = requireIdArray($cloneIds, 'cloned publication indices');
        requirePublicationIndexAccess($PublicationIndex, $sourceId, $canWriteIndex);

        foreach ($cloneIds as $id) {
            requirePublicationIndexAccess($PublicationIndex, $id, $canWriteIndex);
        }

        $result = $CloneService->synchronizeClones(
            $sourceId,
            $cloneIds,
            requireMappingRevision($expectedMappingRevision)
        );

        $result['clone_sync'] = $getSyncInfo($sourceId);
        jsonResponse($result);
    }

    /* DETACH CLONE */ elseif ($action === 'detachClone') {
        $sourceId = requirePositiveId($sourceId, 'source_publication_index_id');
        $cloneId = requirePositiveId($cloneId, 'cloned_publication_index_id');
        requirePublicationIndexAccess($PublicationIndex, $sourceId, $canWriteIndex);
        requirePublicationIndexAccess($PublicationIndex, $cloneId, $canWriteIndex);

        $detached = $CloneService->detachClone($sourceId, $cloneId);

        if (!$detached) {
            throw new RuntimeException('Unable to detach clone. Refresh the clone list.', 409);
        }

        jsonResponse([
            'success' => 1,
            'detached' => true,
            'cloned_publication_index_id' => $cloneId,
            'clone_sync' => $getSyncInfo($sourceId)
        ]);
    }

    /* DELETE CLONE */ elseif ($action === 'deleteClone') {
        $sourceId = requirePositiveId($sourceId, 'source_publication_index_id');
        $cloneId = requirePositiveId($cloneId, 'cloned_publication_index_id');
        requirePublicationIndexAccess($PublicationIndex, $sourceId, $canWriteIndex);
        requirePublicationIndexAccess($PublicationIndex, $cloneId, $canWriteIndex);

        if (($input['confirm_delete'] ?? false) !== true) {
            throw new InvalidArgumentException('Permanent deletion must be explicitly confirmed.');
        }

        $result = $CloneService->deleteClone($sourceId, $cloneId);
        $result['clone_sync'] = $getSyncInfo($sourceId);
        jsonResponse($result);
    }

    /* APPLY SYNCHRONIZATION AND DETACHMENT DECISIONS */ elseif ($action === 'applyCloneChanges') {
        $sourceId = requirePositiveId($sourceId, 'source_publication_index_id');
        $decisions = $input['decisions'] ?? null;

        if (!is_array($decisions) || !array_is_list($decisions) || $decisions === []) {
            throw new InvalidArgumentException('No valid clone decisions were submitted.');
        }

        requirePublicationIndexAccess($PublicationIndex, $sourceId, $canWriteIndex);

        $result = $CloneService->applyCloneChanges(
            $sourceId,
            $decisions,
            requireMappingRevision($expectedMappingRevision)
        );

        $result['clone_sync'] = $getSyncInfo($sourceId);
        jsonResponse($result);
    }

    /* UNKNOWN ACTION */ else {
        jsonResponse(['success' => 0, 'message' => 'Unknown AJAX action.'], 400);
    }

    /* Exception handling */
} catch (JsonException $exception) {
    error_log('[publication_ajax] JSON error: ' . $exception->getMessage());
    jsonResponse(['success' => 0, 'message' => 'Invalid JSON request or data.'], 400);
} catch (InvalidArgumentException $exception) {
    jsonResponse(['success' => 0, 'message' => $exception->getMessage()], 400);
} catch (DomainException $exception) {
    jsonResponse(['success' => 0, 'message' => $exception->getMessage()], 403);
} catch (OutOfBoundsException $exception) {
    jsonResponse(['success' => 0, 'message' => 'Publication index not found.'], 404);
} catch (Throwable $exception) {
    if (get_class($exception) === RuntimeException::class && $exception->getCode() === 409) {
        jsonResponse(['success' => 0, 'message' => $exception->getMessage()], 409);
    }

    // InnoDB may reject one transaction when concurrent writes deadlock.
    if ($exception instanceof PDOException && in_array((int) ($exception->errorInfo[1] ?? 0), [1205, 1213], true)) {
        error_log('[publication_ajax] Lock conflict: ' . $exception->getMessage());
        jsonResponse([
            'success' => 0,
            'message' => 'Concurrent database operation prevented this request. Reload the editor and retry.'
        ], 409);
    }

    error_log(
        '[publication_ajax] ' . $exception->getMessage() .
            ' in ' . $exception->getFile() . ':' . $exception->getLine()
    );

    jsonResponse([
        'success' => 0,
        'message' => 'The requested operation could not be completed.'
    ], 500);
}
