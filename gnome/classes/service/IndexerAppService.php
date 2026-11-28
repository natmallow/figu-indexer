<?php

namespace gnome\classes\service;

use gnome\classes\DBConnection as DBConnection;
use PDO;

// add Models Here as needed
use gnome\classes\model\PublicationIndexCache;
use gnome\classes\model\Indices;

// dom imports
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

class IndexerAppService extends DBConnection
{

    /**
     * @retuns json 
     */
    function publicationHighlight($indices_id, $publication_id)
    {
        $PubIndexCache = new PublicationIndexCache($this->dbc);

        return $PubIndexCache->getPublicationIndexCache(
            $indices_id,
            $publication_id
        );
    }

    // the tracking cache should be called only on indexer save
    public function getTracksValuesFromPublication(
        $indices_id,
        $publication_id
    ): string {
        $sql = "
        SELECT
            PI.tracks,
            P.raw_html
        FROM publication_index PI

        INNER JOIN publications P
            ON P.publication_id = PI.publication_id

        WHERE PI.indices_id = :indices_id
          AND PI.publication_id = :publication_id

        LIMIT 1
    ";

        $stmt = $this->dbc->prepare($sql);

        if ($stmt === false || !$stmt->execute([
            ':indices_id' => $indices_id,
            ':publication_id' => $publication_id
        ])) {
            throw new RuntimeException(
                'Unable to retrieve publication tracks.'
            );
        }

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new RuntimeException(
                'Publication index not found.'
            );
        }

        $trackIds = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'trim',
                        explode(',', $row['tracks'] ?? '')
                    ),
                    static fn($id) => $id !== ''
                )
            )
        );

        $tracks = [];

        if ($trackIds !== []) {
            $tracks = $this->extractTrackValues(
                $row['raw_html'] ?? '',
                $trackIds
            );
        }

        return json_encode([
            'track_info' => [
                'indices_id' => $indices_id,
                'publication_id' => $publication_id,
                'publication_name' => 'TODO',
                'publication_description' => 'TODO',
                'publication_link' => 'TODO'
            ],
            'track_values' => $tracks
        ], JSON_THROW_ON_ERROR);
    }


    private function extractTrackValues(
        string $rawHtml,
        array $trackIds
    ): array {
        if (trim($rawHtml) === '') {
            throw new RuntimeException(
                'Publication HTML is empty.'
            );
        }

        $previousErrorSetting = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument('1.0', 'UTF-8');

            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8">' . $rawHtml,
                LIBXML_NONET
            );

            if (!$loaded) {
                throw new RuntimeException(
                    'Unable to parse publication HTML.'
                );
            }

            $xpath = new DOMXPath($document);
            $nodes = $xpath->query('//track-span[@id]');

            if ($nodes === false) {
                throw new RuntimeException(
                    'Unable to retrieve publication track elements.'
                );
            }

            $trackElements = [];
            $duplicateTrackIds = [];

            foreach ($nodes as $node) {
                if (!$node instanceof DOMElement) {
                    continue;
                }

                $id = $node->getAttribute('id');

                if ($id === '') {
                    continue;
                }

                if (isset($trackElements[$id])) {
                    $duplicateTrackIds[$id] = true;
                    continue;
                }

                $trackElements[$id] = $node;
            }

            $tracks = [];

            foreach ($trackIds as $trackId) {
                $found = false;

                foreach (['en', 'de'] as $language) {
                    $id = $trackId . $language;

                    if (isset($duplicateTrackIds[$id])) {
                        throw new RuntimeException(
                            'Duplicate publication track ID: ' . $id
                        );
                    }

                    if (!isset($trackElements[$id])) {
                        continue;
                    }

                    $found = true;
                    $trackElement = $trackElements[$id];
                    $value = '';

                    foreach ($trackElement->childNodes as $child) {
                        $html = $document->saveHTML($child);

                        if ($html === false) {
                            throw new RuntimeException(
                                'Unable to serialize track content: ' . $id
                            );
                        }

                        $value .= $html;
                    }

                    $tracks[] = [
                        'track' => $id,
                        'value' => $value
                    ];
                }

                if (!$found) {
                    throw new RuntimeException(
                        'Selected track not found in publication: ' . $trackId
                    );
                }
            }

            return $tracks;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorSetting);
        }
    }

    // should extend pagination
    function getAvailableIndices()
    {
        $Indices = new Indices();
        $response = $Indices->fetchIndices();
        return $response;
    }

    // should extend pagination
    function searchAvailableIndices()
    {
        $Indices = new Indices();
        $response = $Indices->fetchIndices();
        return $response;
    }
}
