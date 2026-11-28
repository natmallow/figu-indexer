<?php

namespace gnome\classes\service;

use gnome\classes\DBConnection;
use gnome\classes\model\PublicationIndex;
use gnome\classes\model\PublicationIndexClone;
use gnome\classes\model\PublicationIndexCache;

use PDO;
use Closure;
use RuntimeException;
use InvalidArgumentException;

class PublicationIndexCloneService extends DBConnection
{
    private PublicationIndex $publicationIndex;
    private PublicationIndexClone $publicationIndexClone;
    private PublicationIndexCache $publicationIndexCache;
    private Closure $canWriteIndex;

    public function __construct(
        PDO $connection,
        callable $canWriteIndex
    ) {
        parent::__construct($connection);

        $this->publicationIndex =
            new PublicationIndex($this->dbc);

        $this->publicationIndexClone =
            new PublicationIndexClone($this->dbc);

        $this->publicationIndexCache =
            new PublicationIndexCache($this->dbc);

        $this->canWriteIndex =
            Closure::fromCallable($canWriteIndex);
    }

    public function createClones(
        int $sourceId,
        array $destinationIndexIds,
        int $expectedRevision
    ): array {
        $destinationIndexIds = array_values(
            array_unique(
                array_map('intval', $destinationIndexIds)
            )
        );

        sort($destinationIndexIds);

        if ($destinationIndexIds === []) {
            throw new InvalidArgumentException(
                'No destination indices were selected.'
            );
        }

        return $this->transaction(
            function () use ($sourceId, $destinationIndexIds, $expectedRevision) {
                $source = $this->publicationIndex->assertMappingRevision(
                    $sourceId,
                    $expectedRevision
                );

                $this->assertWriteAccess(
                    (int) $source['indices_id']
                );

                if (
                    $this->publicationIndexClone
                        ->isAttachedClone($sourceId)
                ) {
                    throw new RuntimeException(
                        'An attached clone cannot be used as a source.',
                        409
                    );
                }

                $results = [];

                foreach ($destinationIndexIds as $indicesId) {

                    if (
                        $indicesId <= 0 ||
                        $indicesId === (int) $source['indices_id']
                    ) {
                        throw new InvalidArgumentException(
                            'Invalid destination index.'
                        );
                    }

                    $this->assertWriteAccess($indicesId);

                    $destination = $this->getOrCreateDestination(
                        $indicesId,
                        $source['publication_id']
                    );

                    $destinationId = (int)
                        $destination['publication_index_id'];

                    if (
                        $this->publicationIndexClone
                            ->getCloneRelationship($destinationId)
                        !== null
                    ) {
                        throw new RuntimeException(
                            'Destination already has a clone relationship.',
                            409
                        );
                    }

                    if (
                        $this->publicationIndexClone
                            ->getClonesBySource($destinationId) !== []
                    ) {
                        throw new RuntimeException(
                            'Destination is already a clone source.',
                            409
                        );
                    }

                    $changes = $this->copyMappings(
                        $source,
                        $destination
                    );

                    $this->publicationIndexClone
                        ->createRelationship(
                            $sourceId,
                            $destinationId,
                            (int) $source['mapping_revision']
                        );

                    $results[] = [
                        'publication_index_id' => $destinationId,
                        'indices_id' => $indicesId,
                        'publication_id' => $source['publication_id'],
                        'sync_status' => 'in_sync',
                        'changes' => $changes
                    ];
                }

                return [
                    'success' => 1,
                    'source_publication_index_id' => $sourceId,
                    'clones' => $results
                ];
            },
            true
        );
    }

    public function synchronizeClones(
        int $sourceId,
        array $cloneIds,
        int $expectedRevision
    ): array {
        $cloneIds = array_values(
            array_unique(
                array_map('intval', $cloneIds)
            )
        );

        sort($cloneIds);

        if ($cloneIds === []) {
            throw new InvalidArgumentException(
                'No clones were selected.'
            );
        }

        return $this->transaction(
            function () use ($sourceId, $cloneIds, $expectedRevision) {
                $source = $this->publicationIndex->assertMappingRevision(
                    $sourceId,
                    $expectedRevision
                );

                $this->assertWriteAccess(
                    (int) $source['indices_id']
                );

                $results = [];

                foreach ($cloneIds as $cloneId) {

                    $destination =
                        $this->lockPublicationIndex($cloneId);

                    $this->assertWriteAccess(
                        (int) $destination['indices_id']
                    );

                    $relationship = $this->assertAttachedRelationship(
                        $sourceId,
                        $cloneId
                    );

                    if ($relationship['sync_status'] !== 'out_of_sync') {
                        throw new RuntimeException(
                            'The clone status has changed. '
                            . 'Refresh the clone list before continuing.',
                            409
                        );
                    }

                    $changes = $this->copyMappings(
                        $source,
                        $destination
                    );

                    if (!$this->publicationIndexClone->markInSync(
                        $sourceId,
                        $cloneId,
                        (int) $source['mapping_revision']
                    )) {
                        throw new RuntimeException(
                            'Unable to mark clone as synchronized.',
                            409
                        );
                    }

                    $results[] = [
                        'publication_index_id' => $cloneId,
                        'indices_id' => (int) $destination['indices_id'],
                        'sync_status' => 'in_sync',
                        'changes' => $changes
                    ];
                }

                return [
                    'success' => 1,
                    'clones' => $results
                ];
            },
            true
        );
    }

    public function detachClone(
        int $sourceId,
        int $cloneId
    ): bool {
        return $this->transaction(
            function () use ($sourceId, $cloneId) {

                $source = $this->lockPublicationIndex($sourceId);
                $destination = $this->lockPublicationIndex($cloneId);

                $this->assertWriteAccess(
                    (int) $source['indices_id']
                );

                $this->assertWriteAccess(
                    (int) $destination['indices_id']
                );

                $this->assertAttachedRelationship(
                    $sourceId,
                    $cloneId
                );

                if (!$this->publicationIndexClone->detachClone(
                    $sourceId,
                    $cloneId
                )) {
                    throw new RuntimeException(
                        'Unable to detach clone. Refresh the clone list.',
                        409
                    );
                }

                return true;
            },
            true
        );
    }

    private function copyMappings(
        array $source,
        array $destination
    ): array {
        $sourceId = (int) $source['publication_index_id'];
        $destinationId = (int) $destination['publication_index_id'];

        if (
            $sourceId === $destinationId ||
            $source['publication_id'] !== $destination['publication_id']
        ) {
            throw new RuntimeException(
                'Invalid source or destination publication.'
            );
        }

        $tracksChanged =
            $this->publicationIndex->clonePublicationTracks(
                $sourceId,
                $destinationId
            );

        $keywordChanges =
            $this->publicationIndex->synchronizePublicationKeywords(
                $sourceId,
                $destinationId
            );

        if ($tracksChanged || $keywordChanges['changed']) {
            $this->publicationIndex->incrementMappingRevision(
                $destinationId
            );
        }

        $this->publicationIndexCache->savePublicationIndexCache(
            $destination['indices_id'],
            $destination['publication_id']
        );

        return [
            'tracks_changed' => $tracksChanged,
            'keywords_added' => $keywordChanges['added'],
            'keywords_removed' => $keywordChanges['removed'],
            'keywords_retained' => $keywordChanges['retained']
        ];
    }

    private function lockPublicationIndex(
        int $publicationIndexId
    ): array {
        $sql = "
            SELECT *
            FROM publication_index
            WHERE publication_index_id = :id
            FOR UPDATE
        ";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([
            ':id' => $publicationIndexId
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result === false) {
            throw new \OutOfBoundsException(
                'Publication index not found.'
            );
        }

        return $result;
    }

    private function getOrCreateDestination(
        int $indicesId,
        string $publicationId
    ): array {
        $sql = "
            INSERT INTO publication_index (
                indices_id,
                publication_id,
                publication_index_status
            )
            VALUES (
                :indices_id,
                :publication_id,
                'Not Started'
            )
            ON DUPLICATE KEY UPDATE
                publication_index_id =
                    LAST_INSERT_ID(publication_index_id)
        ";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([
            ':indices_id' => $indicesId,
            ':publication_id' => $publicationId
        ]);

        return $this->lockPublicationIndex(
            (int) $this->dbc->lastInsertId()
        );
    }

    private function assertAttachedRelationship(
        int $sourceId,
        int $cloneId
    ): array {
        $relationship = $this->lockCloneRelationship(
            $sourceId,
            $cloneId
        );

        if ($relationship['sync_status'] === 'detached') {
            throw new RuntimeException(
                'The clone has been detached. Refresh the clone list.',
                409
            );
        }

        return $relationship;
    }

    private function assertWriteAccess(int $indicesId): void
    {
        if (!(($this->canWriteIndex)($indicesId))) {
            throw new \DomainException(
                'You do not have permission to modify this index.'
            );
        }
    }

    private function lockCloneRelationship(
        int $sourceId,
        int $cloneId
    ): array {
        $sql = "
            SELECT *
            FROM publication_index_clones
            WHERE source_publication_index_id = :source_id
              AND cloned_publication_index_id = :clone_id
            FOR UPDATE
        ";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([
            ':source_id' => $sourceId,
            ':clone_id' => $cloneId
        ]);

        $relationship = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($relationship === false) {
            throw new RuntimeException(
                'The clone relationship no longer exists.',
                409
            );
        }

        return $relationship;
    }

    public function applyCloneChanges(
        int $sourceId,
        array $decisions,
        int $expectedRevision
    ): array {
        if ($sourceId <= 0 || $expectedRevision < 0) {
            throw new InvalidArgumentException(
                'Invalid source or mapping revision.'
            );
        }

        $validated = [];

        foreach ($decisions as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException(
                    'Invalid clone decision.'
                );
            }

            $cloneId = filter_var(
                $item['cloned_publication_index_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            $decision = $item['decision'] ?? null;

            if (
                $cloneId === false ||
                $cloneId === $sourceId ||
                !in_array(
                    $decision,
                    ['sync', 'detach', 'later'],
                    true
                )
            ) {
                throw new InvalidArgumentException(
                    'Invalid clone decision.'
                );
            }

            if (array_key_exists($cloneId, $validated)) {
                throw new InvalidArgumentException(
                    'Duplicate clone decision.'
                );
            }

            $validated[$cloneId] = $decision;
        }

        ksort($validated, SORT_NUMERIC);

        return $this->transaction(
            function () use (
                $sourceId,
                $validated,
                $expectedRevision
            ) {
                $source = $this->lockPublicationIndex(
                    $sourceId
                );

                $this->assertWriteAccess(
                    (int) $source['indices_id']
                );

                $sourceRevision =
                    (int) $source['mapping_revision'];

                if ($sourceRevision !== $expectedRevision) {
                    throw new RuntimeException(
                        'The source mappings have changed. '
                        . 'Reload the editor before continuing.',
                        409
                    );
                }

                $destinations = [];
                $synchronized = [];
                $detached = [];
                $postponed = [];

                // Validate and lock all affected records first.
                foreach ($validated as $cloneId => $decision) {

                    $destination =
                        $this->lockPublicationIndex($cloneId);

                    $this->assertWriteAccess(
                        (int) $destination['indices_id']
                    );

                    $relationship =
                        $this->lockCloneRelationship(
                            $sourceId,
                            $cloneId
                        );

                    if (
                        $source['publication_id'] !==
                        $destination['publication_id']
                    ) {
                        throw new RuntimeException(
                            'Invalid destination publication.',
                            409
                        );
                    }

                    if ($decision === 'later') {
                        $postponed[] = $cloneId;
                        continue;
                    }

                    if (
                        $relationship['sync_status'] !==
                        'out_of_sync'
                    ) {
                        throw new RuntimeException(
                            'A clone status has changed. '
                            . 'Refresh the clone list before continuing.',
                            409
                        );
                    }

                    $destinations[$cloneId] = $destination;
                }

                // Apply decisions only after validation succeeds.
                foreach ($destinations as $cloneId => $destination) {

                    $decision = $validated[$cloneId];

                    if ($decision === 'sync') {

                        $changes = $this->copyMappings(
                            $source,
                            $destination
                        );

                        if (!$this->publicationIndexClone->markInSync(
                            $sourceId,
                            $cloneId,
                            $sourceRevision
                        )) {
                            throw new RuntimeException(
                                'Unable to mark clone as synchronized.',
                                409
                            );
                        }

                        $synchronized[] = [
                            'publication_index_id' => $cloneId,
                            'indices_id' =>
                                (int) $destination['indices_id'],
                            'sync_status' => 'in_sync',
                            'changes' => $changes
                        ];

                    } elseif ($decision === 'detach') {

                        $success =
                            $this->publicationIndexClone->detachClone(
                                $sourceId,
                                $cloneId
                            );

                        if (!$success) {
                            throw new RuntimeException(
                                'Unable to detach clone.',
                                409
                            );
                        }

                        $detached[] = $cloneId;
                    }
                }

                return [
                    'success' => 1,
                    'source_publication_index_id' => $sourceId,
                    'mapping_revision' => $sourceRevision,
                    'synchronized' => $synchronized,
                    'detached' => $detached,
                    'postponed' => $postponed
                ];
            },
            true
        );
    }


    public function deleteClone(
        int $sourceId,
        int $cloneId
    ): array {
        if (
            $sourceId <= 0 ||
            $cloneId <= 0 ||
            $sourceId === $cloneId
        ) {
            throw new InvalidArgumentException(
                'Invalid source or clone ID.'
            );
        }

        return $this->transaction(
            function () use ($sourceId, $cloneId) {

                $source = $this->lockPublicationIndex(
                    $sourceId
                );

                $destination = $this->lockPublicationIndex(
                    $cloneId
                );

                $this->assertWriteAccess(
                    (int) $source['indices_id']
                );

                $this->assertWriteAccess(
                    (int) $destination['indices_id']
                );

                $relationship = $this->lockCloneRelationship(
                    $sourceId,
                    $cloneId
                );

                if ($relationship['sync_status'] === 'detached') {
                    throw new RuntimeException(
                        'Detached clones must be managed independently.',
                        409
                    );
                }

                if (
                    $source['publication_id'] !==
                    $destination['publication_id']
                ) {
                    throw new RuntimeException(
                        'Invalid destination publication.',
                        409
                    );
                }

                $indicesId = (int) $destination['indices_id'];
                $publicationId = $destination['publication_id'];

                // Prevent deleting a record referenced by other clones.
                $sql = "
                    SELECT cloned_publication_index_id
                    FROM publication_index_clones
                    WHERE source_publication_index_id = :source_id
                    LIMIT 1
                    FOR UPDATE
                ";

                $stmt = $this->dbc->prepare($sql);

                $stmt->execute([
                    ':source_id' => $cloneId
                ]);

                if ($stmt->fetchColumn() !== false) {
                    throw new RuntimeException(
                        'This clone is referenced as a source '
                        . 'by another publication.',
                        409
                    );
                }

                $stmt->closeCursor();

                // Remove destination keyword and meta associations.
                $sql = "
                    DELETE FROM publication_indices_keyword_meta_link
                    WHERE publication_index_id = :publication_index_id
                ";

                $stmt = $this->dbc->prepare($sql);

                $stmt->execute([
                    ':publication_index_id' => $cloneId
                ]);

                $deletedKeywordLinks = $stmt->rowCount();

                // Remove only answers belonging to the destination index.
                $sql = "
                    DELETE POF
                    FROM publication_indices_optional_field_link POF

                    INNER JOIN indices_optional_field IOF
                        ON IOF.indices_optional_field_id =
                           POF.indices_optional_field_id

                    WHERE POF.publication_id = :publication_id
                      AND IOF.indices_id = :indices_id
                ";

                $stmt = $this->dbc->prepare($sql);

                $stmt->execute([
                    ':publication_id' => $publicationId,
                    ':indices_id' => $indicesId
                ]);

                $deletedOptionalAnswers = $stmt->rowCount();

                $deletedCache =
                    $this->publicationIndexCache
                        ->deletePublicationIndexCache(
                            $indicesId,
                            $publicationId
                        );

                // The clone relationship is removed by ON DELETE CASCADE.
                $sql = "
                    DELETE FROM publication_index
                    WHERE publication_index_id = :publication_index_id
                ";

                $stmt = $this->dbc->prepare($sql);

                $stmt->execute([
                    ':publication_index_id' => $cloneId
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Unable to delete cloned publication index.'
                    );
                }

                return [
                    'success' => 1,
                    'deleted' => true,
                    'source_publication_index_id' => $sourceId,
                    'cloned_publication_index_id' => $cloneId,
                    'indices_id' => $indicesId,
                    'publication_id' => $publicationId,

                    'deleted_records' => [
                        'keyword_meta_links' => $deletedKeywordLinks,
                        'optional_answers' => $deletedOptionalAnswers,
                        'cache' => $deletedCache,
                        'publication_index' => 1
                    ]
                ];
            },
            true
        );
    }

}