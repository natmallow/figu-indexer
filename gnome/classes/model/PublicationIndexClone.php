<?php


namespace gnome\classes\model;

use PDO;
use RuntimeException;

class PublicationIndexClone
{
    private PDO $dbc;

    public function __construct(PDO $dbc)
    {
        $this->dbc = $dbc;
    }

    private function requireTransaction(): void
    {
        if (!$this->dbc->inTransaction()) {
            throw new RuntimeException(
                'Clone relationship modifications require '
                    . 'an active database transaction.'
            );
        }

        if (
            $this->dbc->getAttribute(PDO::ATTR_ERRMODE)
            !== PDO::ERRMODE_EXCEPTION
        ) {
            throw new RuntimeException(
                'Clone transactions require PDO exception mode.'
            );
        }
    }

    public function getClonesBySource(int $sourceId): array
    {
        $sql = "
            SELECT
                PIC.*,
                PI.indices_id,
                PI.publication_id,
                PI.updated_date,
                PI.mapping_revision
            FROM publication_index_clones PIC
            INNER JOIN publication_index PI
                ON PI.publication_index_id =
                   PIC.cloned_publication_index_id
            WHERE PIC.source_publication_index_id = :source_id
            ORDER BY PI.indices_id
        ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':source_id' => $sourceId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getCloneRelationship(int $cloneId): ?array
    {
        $sql = "
            SELECT *
            FROM publication_index_clones
            WHERE cloned_publication_index_id = :clone_id
        ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':clone_id' => $cloneId
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result === false ? null : $result;
    }

    public function createRelationship(
        int $sourceId,
        int $cloneId,
        int $revision
    ): void {
        $this->requireTransaction();
        if ($sourceId === $cloneId) {
            throw new RuntimeException(
                'A publication index cannot clone itself.'
            );
        }

        $sql = "
            INSERT INTO publication_index_clones (
                source_publication_index_id,
                cloned_publication_index_id,
                sync_status,
                last_synced_revision,
                last_synced_at
            )
            VALUES (
                :source_id,
                :clone_id,
                'in_sync',
                :revision,
                CURRENT_TIMESTAMP(6)
            )
        ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':source_id' => $sourceId,
            ':clone_id' => $cloneId,
            ':revision' => $revision
        ]);
    }

    public function markOutOfSync(int $sourceId): int
    {
        $this->requireTransaction();
        $sql = "
            UPDATE publication_index_clones
            SET sync_status = 'out_of_sync'
            WHERE source_publication_index_id = :source_id
              AND sync_status = 'in_sync'
        ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':source_id' => $sourceId
        ]);

        return $stmt->rowCount();
    }

    public function markInSync(
        int $sourceId,
        int $cloneId,
        int $revision
    ): bool {
        $this->requireTransaction();
        $sql = "
            UPDATE publication_index_clones
            SET
                sync_status = 'in_sync',
                last_synced_revision = :revision,
                last_synced_at = CURRENT_TIMESTAMP(6)
            WHERE cloned_publication_index_id = :clone_id
              AND source_publication_index_id = :source_id
              AND sync_status <> 'detached'
        ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':revision' => $revision,
            ':clone_id' => $cloneId,
            ':source_id' => $sourceId
        ]);

        return $stmt->rowCount() > 0;
    }

    public function detachClone(
        int $sourceId,
        int $cloneId
    ): bool {
        $this->requireTransaction();
        $sql = "
            UPDATE publication_index_clones
            SET
                sync_status = 'detached',
                detached_at = CURRENT_TIMESTAMP(6)
            WHERE cloned_publication_index_id = :clone_id
              AND source_publication_index_id = :source_id
              AND sync_status <> 'detached'
        ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':clone_id' => $cloneId,
            ':source_id' => $sourceId
        ]);

        return $stmt->rowCount() > 0;
    }

    public function hasAttachedClones(int $sourceId): bool
    {
        $sql = "
            SELECT EXISTS (
                SELECT 1
                FROM publication_index_clones
                WHERE source_publication_index_id = :source_id
                  AND sync_status <> 'detached'
            )
        ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':source_id' => $sourceId
        ]);

        return (bool) $stmt->fetchColumn();
    }

    public function isAttachedClone(int $publicationIndexId): bool
    {
        $sql = "
            SELECT EXISTS (
                SELECT 1
                FROM publication_index_clones
                WHERE cloned_publication_index_id = :clone_id
                  AND sync_status <> 'detached'
            )
        ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':clone_id' => $publicationIndexId
        ]);

        return (bool) $stmt->fetchColumn();
    }
}
