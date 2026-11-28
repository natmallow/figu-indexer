<?php

namespace gnome\classes\model;

use gnome\classes\DBConnection as DBConnection;
use PDO;
// add file Here as needed
use gnome\classes\service\IndexerAppService;

class PublicationIndexCache extends DBConnection
{

    /**
     * writes cache to DB called after save tracks on publicationIndex
     */

    public function savePublicationIndexCache(
        $indices_id,
        $publication_id
    ): void {
        $appService = new IndexerAppService($this->dbc);

        $responseJson = $appService->getTracksValuesFromPublication(
            $indices_id,
            $publication_id
        );

        $sql = "
        INSERT INTO publication_index_cache (
            indices_id,
            publication_id,
            track_value_json
        )
        VALUES (
            :indices_id,
            :publication_id,
            :track_value_json
        )
        ON DUPLICATE KEY UPDATE
            track_value_json = :updated_track_value_json
    ";

        $pdoc = $this->dbc->prepare($sql);

        if ($pdoc === false) {
            throw new \RuntimeException(
                'Unable to prepare publication index cache query.'
            );
        }

        $params = [
            ':indices_id' => $indices_id,
            ':publication_id' => $publication_id,
            ':track_value_json' => $responseJson,
            ':updated_track_value_json' => $responseJson
        ];

        if (!$pdoc->execute($params)) {
            throw new \RuntimeException(
                'Unable to save publication index cache.'
            );
        }
    }

    /**
     * @retuns json
     */

    public function getPublicationIndexCache(
        $indices_id,
        $publication_id
    ): array|false {
        $sql = "
        SELECT *
        FROM publication_index_cache
        WHERE indices_id = :indices_id
          AND publication_id = :publication_id
        LIMIT 1
    ";

        $stmt = $this->dbc->prepare($sql);

        if ($stmt === false) {
            throw new \RuntimeException(
                'Unable to prepare cache retrieval query.'
            );
        }

        if (!$stmt->execute([
            ':indices_id' => $indices_id,
            ':publication_id' => $publication_id
        ])) {
            throw new \RuntimeException(
                'Unable to retrieve publication index cache.'
            );
        }

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function deletePublicationIndexCache(
        int $indices_id,
        string $publication_id
    ): int {
        $sql = "
        DELETE FROM publication_index_cache
        WHERE indices_id = :indices_id
          AND publication_id = :publication_id
    ";

        $stmt = $this->dbc->prepare($sql);

        if ($stmt === false) {
            throw new \RuntimeException(
                'Unable to prepare cache deletion query.'
            );
        }

        if (!$stmt->execute([
            ':indices_id' => $indices_id,
            ':publication_id' => $publication_id
        ])) {
            throw new \RuntimeException(
                'Unable to delete publication index cache.'
            );
        }

        return $stmt->rowCount();
    }
}
