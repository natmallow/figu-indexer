<?php

namespace gnome\classes\model;

use gnome\classes\DBConnection as DBConnection;
use PDO;

use gnome\classes\model\Keyword;

class PublicationIndex extends DBConnection
{

    private $table = 'publication_index';

    protected $KeyWords;

    public function __construct(?PDO $connection = null)
    {
        parent::__construct($connection);

        $this->KeyWords = new Keyword($this->dbc);
    }

    /**
     * Decontaminates text by removing unwanted characters and ensuring proper encoding.
     *
     * @param string $text Text to be decontaminated.
     * @param bool $remove_tags Remove HTML tags.
     * @param bool $remove_line_breaks Remove line breaks and excess whitespace.
     * @param bool $remove_BOM Remove Byte Order Mark (BOM) if present.
     * @param bool $ensure_utf8_encoding Ensure text is UTF-8 encoded.
     * @param bool $ensure_quotes_are_properly_displayed Ensure quotes are displayed correctly.
     * @param bool $decode_html_entities Decode HTML entities.
     * @return string Decontaminated text.
     */
    function decontaminate_text(
        $text,
        $remove_tags = true,
        $remove_line_breaks = true,
        $remove_BOM = true,
        $ensure_utf8_encoding = true,
        $ensure_quotes_are_properly_displayed = true,
        $decode_html_entities = true
    ) {
        if ('' === $text || !is_string($text)) {
            return $text;
        }

        // Remove <script> and <style> tags entirely
        $text = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $text);
        $text = str_replace(']]>', ']]&gt;', $text);

        if ($remove_tags) {
            $text = strip_tags($text);
        }

        if ($remove_line_breaks) {
            $text = preg_replace('/[\r\n\t ]+/', ' ', $text);
            $text = trim($text);
        }

        if ($remove_BOM) {
            if (0 === strpos(bin2hex($text), 'efbbbf')) {
                $text = substr($text, 3);
            }
        }

        if ($ensure_utf8_encoding) {
            if (mb_detect_encoding($text, 'UTF-8', true) !== 'UTF-8') {
                $text = mb_convert_encoding($text, 'UTF-8');
            }
        }

        if ($ensure_quotes_are_properly_displayed) {
            $text = str_replace('&quot;', '"', $text);
        }

        if ($decode_html_entities) {
            $text = html_entity_decode($text);
        }

        return $text;
    }



    public function getIndexPublication(int $index_id, string $publication_id): array
    {
        /**
         * Existing workaround for MySQL ONLY_FULL_GROUP_BY.
         *
         * Prefer correcting all aggregate queries so this session override
         * can eventually be removed.
         */
        $stmt = $this->dbc->prepare("SET SESSION sql_mode = ''");
        $stmt->execute();

        /**
         * Prevent GROUP_CONCAT from truncating large keyword/meta JSON results.
         */
        $stmt = $this->dbc->prepare(
            'SET SESSION group_concat_max_len = @@max_allowed_packet'
        );
        $stmt->execute();

        $sql = "SELECT
            PI.publication_index_status,
            PI.publication_index_id,
            PI.summary,
            PI.notes,
            PI.tracks,
            PI.mapping_revision,
            COALESCE(
                CONCAT(
                    '[',
                    GROUP_CONCAT(
                        DISTINCT JSON_OBJECT(
                            'id',
                            K.publication_keyword_id,

                            'locked',
                            K.is_master_keyword,

                            'value',
                            K.keyword,

                            'metas',
                            COALESCE(
                                JSON_EXTRACT(KM.metas, '$'),
                                JSON_ARRAY()
                            )
                        )
                        ORDER BY K.keyword
                        SEPARATOR ','
                    ),
                    ']'
                ),
                JSON_ARRAY()
            ) AS keywords
        FROM publication_index PI

        LEFT JOIN (
            SELECT DISTINCT
                keyword_source.publication_index_id,
                PK.publication_keyword_id,
                PK.keyword,
                CASE
                    WHEN IMLKL.publication_keyword_id IS NOT NULL
                    THEN TRUE
                    ELSE FALSE
                END AS is_master_keyword
            FROM (
                /*
                 * Keywords assigned directly to the publication index.
                 */
                SELECT DISTINCT
                    PML.publication_index_id,
                    PML.publication_keyword_id
                FROM publication_indices_keyword_meta_link PML

                UNION

                /*
                 * Master keywords available to the index.
                 *
                 * UNION, rather than UNION ALL, prevents a keyword ID
                 * from being repeated when it exists in both sources.
                 */
                SELECT DISTINCT
                    PI2.publication_index_id,
                    IMLKL2.publication_keyword_id
                FROM publication_index PI2
                INNER JOIN indices_master_list_keyword_link IMLKL2
                    ON IMLKL2.indices_id = PI2.indices_id
            ) keyword_source

            INNER JOIN publication_index PI3
                ON PI3.publication_index_id =
                   keyword_source.publication_index_id

            INNER JOIN publication_keyword PK
                ON PK.publication_keyword_id =
                   keyword_source.publication_keyword_id

            LEFT JOIN indices_master_list_keyword_link IMLKL
                ON IMLKL.publication_keyword_id =
                   keyword_source.publication_keyword_id
               AND IMLKL.indices_id = PI3.indices_id
        ) K
            ON K.publication_index_id = PI.publication_index_id

        LEFT JOIN (
            /*
             * Aggregate metadata separately so each keyword is returned once,
             * regardless of how many metadata records it has.
             */
            SELECT
                PML.publication_index_id,
                PML.publication_keyword_id,
                CONCAT(
                    '[',
                    GROUP_CONCAT(
                        DISTINCT JSON_OBJECT(
                            'value',
                            IKM.meta,

                            'id',
                            IKM.indices_keyword_meta_id
                        )
                        ORDER BY IKM.indices_keyword_meta_id
                        SEPARATOR ','
                    ),
                    ']'
                ) AS metas
            FROM publication_indices_keyword_meta_link PML

            INNER JOIN indices_keyword_meta IKM
                ON IKM.indices_keyword_meta_id =
                   PML.indices_keyword_meta_id

            GROUP BY
                PML.publication_index_id,
                PML.publication_keyword_id
        ) KM
            ON KM.publication_index_id = PI.publication_index_id
           AND KM.publication_keyword_id =
               K.publication_keyword_id

        WHERE PI.publication_id = :publication_id
          AND PI.indices_id = :indices_id

        GROUP BY
            PI.publication_index_status,
            PI.publication_index_id,
            PI.summary,
            PI.notes,
            PI.tracks,
            PI.mapping_revision
       ";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([
            ':publication_id' => $publication_id,
            ':indices_id' => $index_id,
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result === false) {
            return [];
        }

        $keywordsJson = $result['keywords'] ?? '[]';

        $keywords = json_decode(
            $keywordsJson,
            false,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($keywords)) {
            throw new \UnexpectedValueException(
                'Invalid publication keyword data.'
            );
        }

        $keywords = array_values(
            array_filter(
                $keywords,
                static fn($keyword): bool =>
                is_object($keyword) &&
                    isset($keyword->id)
            )
        );

        foreach ($keywords as $keyword) {
            if (!is_object($keyword)) {
                continue;
            }

            /*
         * Defensive support for output such as:
         *
         * "metas": "[]"
         *
         * The corrected SQL should return:
         *
         * "metas": []
         */
            if (isset($keyword->metas) && is_string($keyword->metas)) {
                $decodedMetas = json_decode($keyword->metas);

                $keyword->metas = (
                    json_last_error() === JSON_ERROR_NONE &&
                    is_array($decodedMetas)
                )
                    ? $decodedMetas
                    : [];
            }

            if (!isset($keyword->metas) || !is_array($keyword->metas)) {
                $keyword->metas = [];
                continue;
            }

            /*
         * Remove metadata records with missing or null IDs.
         */
            $keyword->metas = array_values(
                array_filter(
                    $keyword->metas,
                    static function ($meta): bool {
                        return is_object($meta)
                            && isset($meta->id)
                            && $meta->id !== null;
                    }
                )
            );
        }

        $result['keywords'] = $keywords;

        return $result;
    }


    public function assertMappingRevision(
        int $publicationIndexId,
        int $expectedRevision
    ): array {
        $record = $this->lockMappingRecord(
            $publicationIndexId
        );

        if ((int) $record['mapping_revision'] !== $expectedRevision) {
            throw new \RuntimeException(
                'Another user has modified this publication. '
                    . 'Reload the editor before saving or cloning.',
                409
            );
        }

        return $record;
    }


    function REMOVEgetIndexPublication($index_id, $publication_id)
    {

        /**
         * work around for the following error Error Code: 1140.
         * In aggregated query without GROUP BY,
         * expression #1 of SELECT list contains nonaggregated
         * column 'singlestring.publication_index_status';
         *  this is incompatible with sql_mode = only_full_group_by
         */
        $sql = "SET sql_mode = ''";
        $stmt = $this->dbc->prepare($sql);
        $stmt->execute();

        /**
         * concat defaults to 1049kb this sets it to the max packet size allowed which is 250mb
         */
        $sql = "SET SESSION group_concat_max_len  = @@max_allowed_packet;";
        $stmt = $this->dbc->prepare($sql);
        $stmt->execute();


        // JSON_REMOVE( keyword, '$.metas[0]' ) AS kwords
        // JSON_REMOVE( keyword, CONCAT( '$.metas[', json_length( keyword->'$.metas' )-1, ']' ) ) AS kwords
        $sql = "SELECT 
            publication_index_status,
            publication_index_id,
            summary,
            notes,
            tracks,
            CONCAT('[', GROUP_CONCAT(keyword), ']') AS keywords
         FROM
            (SELECT 
                publication_index_status,
                publication_index_id,
                summary,
                notes,
                tracks,
                CONCAT('{\"id\":\"',keyword_id,'\",
                    \"locked\":', IF(m_publication_keyword_id IS NOT NULL, 'true', 'false'), ', 
                \"value\":\"',keyword, '\", \"metas\":[',GROUP_CONCAT( meta ),']}') AS keyword
            FROM
                (SELECT 
                    PI.publication_index_status AS publication_index_status,
                    PI.publication_index_id AS publication_index_id,
                    PI.summary AS summary,
                    PI.notes AS notes,
                    PI.tracks AS tracks,
                    PK.keyword AS keyword,
                    PK.publication_keyword_id AS keyword_id,
                    IMLKL.publication_keyword_id AS m_publication_keyword_id,
                    JSON_OBJECT('value',IKM.meta,'id',IKM.indices_keyword_meta_id) AS meta
                FROM
                    publication_index PI
                LEFT JOIN publication_indices_keyword_meta_link PML ON PI.publication_index_id = PML.publication_index_id
                LEFT JOIN publication_keyword PK ON PML.publication_keyword_id = PK.publication_keyword_id 
                LEFT JOIN indices_keyword_meta IKM ON PML.indices_keyword_meta_id = IKM.indices_keyword_meta_id
                LEFT JOIN indices_master_list_keyword_link IMLKL ON PK.publication_keyword_id = IMLKL.publication_keyword_id AND IMLKL.indices_id = PI.indices_id
                WHERE
                    PI.publication_id = :publication_id
                        AND PI.indices_id = :indices_id
                        ) keysMeta
                GROUP BY keyword
                ) 
            formatjson;";












        $stmt = $this->dbc->prepare($sql);

        $params = [':publication_id' => $publication_id, ':indices_id' => $index_id];
        // echo $this->showquery( $sql, $params );
        // exit();
        $stmt->execute($params);

        $rtnObj =  $stmt->fetch(PDO::FETCH_ASSOC);

        //  echo '<pre>';
        $jsonObj = [];
        $jsonObj = isset($rtnObj['keywords']) ? json_decode($rtnObj['keywords']) : [];

        //  print_r( $rtnObj['keywords'] );
        // $this->decontaminate_text($rtnObj['keywords']);
        // echo "<pre>";
        //  print_r( $rtnObj['keywords'] );
        //  $decoded_text = json_decode( $rtnObj['keywords'], true );

        //  echo json_last_error_msg() . ' - ' . json_last_error();

        //  die();


        for ($i = 0; $i < count($jsonObj); $i++) {

            for ($n = 0; $n < count($jsonObj[$i]->metas); $n++) {
                if (is_null($jsonObj[$i]->metas[$n]->id)) {
                    array_splice($jsonObj[$i]->metas, $n, 1);
                }
            }
        }

        $rtnObj['keywords'] = $jsonObj;
        //     echo '<pre>';
        // var_dump( $rtnObj  );
        // echo '</pre>';

        // die();
        return $rtnObj;
    }


    function getIndexPublications($id, $pub_type = null)
    {
        $pubInsert = is_null($pub_type) ? "" : "WHERE P.publication_type_id = :pub_type";

        // Corrected SQL query
        $sql = "SELECT P.publication_id, P.is_ready,
                IFNULL(
                    (
                        SELECT PUI.publication_index_status 
                        FROM publication_index AS PUI 
                        WHERE PUI.publication_id = P.publication_id
                        AND PUI.indices_id = :id
                    ), 'Not Started'
                ) AS indexing_status,
                CASE
                    WHEN EXISTS (
                        SELECT 1
                        FROM indicies_master_keyword_publication_status AS PSS 
                        WHERE PSS.publication_id = P.publication_id
                        AND PSS.indices_id = :id
                        AND PSS.search_complete = 0
                    ) THEN 'inprogress'
                    WHEN NOT EXISTS (
                        SELECT 1
                        FROM indicies_master_keyword_publication_status AS PSS 
                        WHERE PSS.publication_id = P.publication_id
                        AND PSS.indices_id = :id
                    ) THEN 'N/A'
                    ELSE 'completed'
                END AS keyword_search_status,
                GROUP_CONCAT(
                    CASE
                        WHEN PK.keyword IS NOT NULL THEN PK.keyword
                    END
                    ORDER BY PK.keyword SEPARATOR ', '
                ) AS keywords_found 
                FROM publications AS P
                LEFT JOIN indicies_master_keyword_publication_status AS PSS ON P.publication_id = PSS.publication_id AND PSS.indices_id = :id
                LEFT JOIN publication_keyword AS PK ON PK.publication_keyword_id = PSS.publication_keyword_id AND PSS.is_word_found = 1
                $pubInsert
                GROUP BY P.publication_id, P.is_ready
                ORDER BY LENGTH(P.publication_id), P.publication_id";

        $stmt = $this->dbc->prepare($sql);

        $params = [':id' => $id];

        if (!is_null($pub_type)) {
            $params[':pub_type'] = $pub_type;
        }

        $stmt->execute($params);

        $response = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $response;
    }


    function getIndexKeywordMeta($index_id)
    {
        $sql = 'SELECT * FROM indices_keyword_meta WHERE indices_id = :indices_id';

        $stmt = $this->dbc->prepare($sql);

        $params = [':indices_id' => $index_id];

        $stmt->execute($params);

        return $stmt->fetchAll();
    }


    public function addKeywordMeta(
        $publication_index_id,
        $publication_keyword_id,
        $indices_keyword_meta_id
    ): void {
        $sql = "
        INSERT INTO publication_indices_keyword_meta_link (
            publication_index_id,
            publication_keyword_id,
            indices_keyword_meta_id
        )
        VALUES (
            :publication_index_id,
            :publication_keyword_id,
            :indices_keyword_meta_id
        )
        ON DUPLICATE KEY UPDATE
            indices_keyword_meta_id = indices_keyword_meta_id
    ";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([
            ':publication_index_id' => $publication_index_id,
            ':publication_keyword_id' => $publication_keyword_id,
            ':indices_keyword_meta_id' => $indices_keyword_meta_id
        ]);
    }


    function removeKeywordMeta($publication_index_id, $publication_keyword_id, $indices_keyword_meta_id)
    {

        $sql = "DELETE FROM publication_indices_keyword_meta_link
                WHERE publication_index_id = :publication_index_id AND
                publication_keyword_id = :publication_keyword_id AND
                indices_keyword_meta_id = :indices_keyword_meta_id
            ";

        $params = [
            ':publication_index_id' => $publication_index_id,
            ':publication_keyword_id' => $publication_keyword_id,
            ':indices_keyword_meta_id' => $indices_keyword_meta_id
        ];

        $stmt = $this->dbc->prepare($sql);
        //  echo $this->showquery( $sql, $params );
        //  exit();
        $stmt->execute($params);
    }


    //gets a single publication with the associated index
    function getIndexPublicationStatus($index_id, $publication_id)
    {
        $sql = "SELECT 
	            IFNULL(
                    (SELECT PIS.publication_index_status 	
	                 FROM publication_index AS PIS 
                     WHERE PIS.indices_id = :index_id 
                     AND PIS.publication_id = P.publication_id ),'Not Started') AS indexing_status
                FROM publications AS P WHERE publication_id = :publication_id";

        $stmt = $this->dbc->prepare($sql);

        $params = [':publication_id' => $publication_id, ':index_id' => $index_id];

        $stmt->execute($params);

        return $stmt->fetch();
    }


    function getPublicationStatusLookup()
    {

        $sql = 'SELECT * FROM publication_status_lookup';

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute();

        return $stmt->fetchAll();
    }


    // KEITH TODO LOOK HERE
    // saveStatus( $index_id, $publication_id, $indexing_status )
    public function saveIndexPublication(
        $indices_id,
        $publication_id,
        $publication_index_status,
        $notes,
        $tracks,
        $summary
    ) {
        return $this->mappingTransaction(
            function () use (
                $indices_id,
                $publication_id,
                $publication_index_status,
                $notes,
                $tracks,
                $summary
            ) {
                // Initialize the record if it does not already exist.
                $sql = "
                INSERT INTO publication_index (
                    indices_id,
                    publication_id,
                    publication_index_status
                )
                VALUES (
                    :indices_id,
                    :publication_id,
                    :publication_index_status
                )
                ON DUPLICATE KEY UPDATE
                    publication_index_id =
                        LAST_INSERT_ID(publication_index_id)
            ";

                $stmt = $this->dbc->prepare($sql);

                $stmt->execute([
                    ':indices_id' => $indices_id,
                    ':publication_id' => $publication_id,
                    ':publication_index_status' =>
                    $publication_index_status
                ]);

                $publicationIndexId = (int) $this->dbc->lastInsertId();

                $current = $this->lockMappingRecord(
                    $publicationIndexId
                );

                $tracks = $this->normalizeMappingTracks($tracks);

                $currentTracks = $this->normalizeMappingTracks(
                    $current['tracks']
                );

                $incomingTrackIds = explode(',', $tracks);
                $currentTrackIds = explode(',', $currentTracks);

                sort($incomingTrackIds, SORT_STRING);
                sort($currentTrackIds, SORT_STRING);

                $tracksChanged = $incomingTrackIds !== $currentTrackIds;

                if ($tracksChanged) {
                    $this->assertMappingEditable(
                        $publicationIndexId
                    );
                } else {
                    $tracks = $current['tracks'];
                }

                $sql = "
                UPDATE publication_index
                SET
                    publication_index_status =
                        :publication_index_status,
                    notes = :notes,
                    tracks = :tracks,
                    summary = :summary
                WHERE publication_index_id =
                    :publication_index_id
            ";

                $stmt = $this->dbc->prepare($sql);

                $stmt->execute([
                    ':publication_index_status' =>
                    $publication_index_status,
                    ':notes' => $notes,
                    ':tracks' => $tracks,
                    ':summary' => $summary,
                    ':publication_index_id' =>
                    $publicationIndexId
                ]);

                if ($tracksChanged) {
                    $this->incrementMappingRevision(
                        $publicationIndexId
                    );
                }

                return (string) $publicationIndexId;
            }
        );
    }

    private function normalizeMappingTracks($tracks): string
    {
        $trackIds = array_map(
            'trim',
            explode(',', (string) ($tracks ?? ''))
        );

        $trackIds = array_values(
            array_unique(
                array_filter(
                    $trackIds,
                    static fn($trackId) => $trackId !== ''
                )
            )
        );

        return implode(',', $trackIds);
    }


    function addMissingIndexPublication($indices_id, $publication_id, $publication_index_status = 'Not Started', $notes = '', $tracks = '', $summary = '')
    {
        try {
            // First, check if the record exists
            $checkSql = "SELECT 1 FROM publication_index WHERE indices_id = :indices_id AND publication_id = :publication_id";

            $checkStmt = $this->dbc->prepare($checkSql);
            $params = [':indices_id' => $indices_id, ':publication_id' => $publication_id];
            $checkStmt->execute($params);

            error_log("addMissingIndexPublication => " . $this->showquery($checkSql, $params) . "\n");
            // echo $this->showquery( $sql, $params );
            // exit();


            if (!$checkStmt->fetch()) {
                // If record does not exist, insert it
                $insertSql = "INSERT INTO publication_index (indices_id, publication_id, publication_index_status, notes, tracks, summary) 
                              VALUES (:indices_id, :publication_id, :publication_index_status, :notes, :tracks, :summary)";

                $insertStmt = $this->dbc->prepare($insertSql);
                $insertStmt->execute([
                    ':indices_id' => $indices_id,
                    ':publication_id' => $publication_id,
                    ':publication_index_status' => $publication_index_status,
                    ':notes' => $notes,
                    ':tracks' => $tracks,
                    ':summary' => $summary
                ]);

                return $this->dbc->lastInsertId();
            }
        } catch (\PDOException $e) {
            error_log('Error executing saveIndexPublication: ' . $e->getMessage());
            return null;
        }
    }


    public function saveOptionalQuestionsAnswers($optionalFieldsArr): void
    {
        if ($optionalFieldsArr === '' || $optionalFieldsArr === null) {
            return;
        }

        $fields = json_decode(
            $optionalFieldsArr,
            false,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($fields)) {
            throw new \InvalidArgumentException(
                'Invalid optional field answers.'
            );
        }

        if ($fields === []) {
            return;
        }

        $sql = "
        INSERT INTO publication_indices_optional_field_link (
            publication_id,
            indices_optional_field_id,
            optional_field_value
        )
        VALUES (
            :publication_id,
            :indices_optional_field_id,
            :optional_field_value
        )
        ON DUPLICATE KEY UPDATE
            optional_field_value = :updated_optional_field_value
    ";

        $stmt = $this->dbc->prepare($sql);

        foreach ($fields as $value) {
            $stmt->execute([
                ':publication_id' =>
                $value->publication_id,

                ':indices_optional_field_id' =>
                $value->indices_optional_field_id,

                ':optional_field_value' =>
                $value->optional_field_value,

                ':updated_optional_field_value' =>
                $value->optional_field_value
            ]);
        }
    }


    function updateIndexPublicationStatus($indices_id, $publication_id, $publication_index_status)
    {
        $sql = "UPDATE publication_index SET 
                publication_index_status = :publication_index_status
                WHERE publication_id = :publication_id 
                AND indices_id = :indices_id";

        $params = [
            ':publication_id' => $publication_id,
            ':indices_id' => $indices_id,
            ':publication_index_status' => $publication_index_status
        ];

        $stmt = $this->dbc->prepare($sql);
        // echo $this->showquery( $sql, $params );
        // exit();
        $stmt->execute($params);

        return $this->dbc->lastInsertId();
    }


    public function linkSaveKeywords(
        $publication_index_id,
        $keyWordsStr
    ): array {
        $publicationIndexId = (int) $publication_index_id;

        return $this->mappingTransaction(
            function () use (
                $publicationIndexId,
                $keyWordsStr
            ) {
                $this->lockMappingRecord($publicationIndexId);

                $this->assertMappingEditable(
                    $publicationIndexId
                );

                $wordLinks = $this->KeyWords->saveKeywordsGetIds(
                    $keyWordsStr
                );

                if (!is_array($wordLinks)) {
                    throw new \RuntimeException(
                        'Unable to retrieve keyword IDs.'
                    );
                }

                if ($wordLinks === []) {
                    return [];
                }

                $insertedCount = $this->addKeywordLinks(
                    $publicationIndexId,
                    $wordLinks
                );

                if ($insertedCount > 0) {
                    $this->incrementMappingRevision(
                        $publicationIndexId
                    );
                }

                return $wordLinks;
            }
        );
    }

    // maybe problem with the IGNORE for refresh 
    private function addKeywordLinks(
        $publication_index_id,
        $wordLinks = []
    ): int {
        $insertedCount = 0;

        if ($wordLinks === []) {
            return $insertedCount;
        }

        $sql = "
            INSERT INTO publication_indices_keyword_meta_link (
                publication_index_id,
                publication_keyword_id,
                indices_keyword_meta_id
            )
            VALUES (
                :publication_index_id,
                :publication_keyword_id,
                0
            )
            ON DUPLICATE KEY UPDATE
                publication_keyword_id = publication_keyword_id
        ";

        $stmt = $this->dbc->prepare($sql);

        foreach (array_unique($wordLinks) as $keywordId) {
            $stmt->execute([
                ':publication_index_id' => $publication_index_id,
                ':publication_keyword_id' => $keywordId
            ]);

            $insertedCount += $stmt->rowCount();
        }

        return $insertedCount;
    }


    /**
     * called from ajax
     * unlinks keword and the keywords meta from publication
     */
    public function unlinkKeywordAndMeta(
        $publication_index_id,
        $publication_keyword_id
    ): int {
        $publicationIndexId = (int) $publication_index_id;
        $keywordId = (int) $publication_keyword_id;

        return $this->mappingTransaction(
            function () use (
                $publicationIndexId,
                $keywordId
            ) {
                $this->lockMappingRecord(
                    $publicationIndexId
                );

                $this->assertMappingEditable(
                    $publicationIndexId
                );

                $keywordIds = $this->getPublicationKeywordIds(
                    $publicationIndexId
                );

                if (!in_array($keywordId, $keywordIds, true)) {
                    return 0;
                }

                $deletedCount = $this->deleteKeywordMappings(
                    $publicationIndexId,
                    $keywordId
                );

                if ($deletedCount > 0) {
                    $this->incrementMappingRevision(
                        $publicationIndexId
                    );
                }

                return $deletedCount;
            }
        );
    }


    private function deleteKeywordMappings(
        int $publicationIndexId,
        int $keywordId
    ): int {
        $sql = "
        DELETE FROM publication_indices_keyword_meta_link
        WHERE publication_index_id = :publication_index_id
          AND publication_keyword_id = :publication_keyword_id
    ";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([
            ':publication_index_id' => $publicationIndexId,
            ':publication_keyword_id' => $keywordId
        ]);

        return $stmt->rowCount();
    }

    function getPublication($id)
    {
        $sql = "SELECT publication_id,
            german,
            english,
            english_name,
            german_name,
            author,
            date,
            raw_html,
            publication_type_id,
            is_ready,
            title,
            notes
        FROM {$this->table}  
        WHERE publication_id = :publication_id";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([':publication_id' => $id]);

        return $stmt->fetchAll();
    }


    function makePublication($id) {}


    function deletePublication($id) {}


    function updatePublication()
    {

        $sql = "UPDATE {$this->table} SET 
                    notes = :notes, 
                    raw_html = :raw_html, 
                    updated_by = :updated_by 
                    WHERE publication_id = :publication_id";

        $stmt = $this->dbc->prepare($sql);

        $sqlBind = [
            ':notes' => filter_input(INPUT_POST, 'notes'),
            ':raw_html' => filter_input(INPUT_POST, 'raw_html'),
            //            ':Publication_date' => date( 'Y-m-d H:i:s', strtotime( $post[ 'Publication_date' ] ) ),
            ':updated_by' => isset($_SESSION['username']) ? $_SESSION['username'] : 'none',
            ':publication_id' => filter_input(INPUT_POST, 'publication_id')
        ];

        //       echo $this->showquery( $sql, $sqlBind );
        // die();
        $stmt->execute($sqlBind);

        $insertId = filter_input(INPUT_POST, 'publication_id');

        $stmt = null;

        return $insertId;
    }

    function bulkUpdate(
        int $indices_id,
        array $publication_ids,
        string $publication_status = 'Not Started'
    ): int {
        if (empty($publication_ids)) {
            return 0;
        }

        $values = [];
        $params = [];

        foreach (array_values($publication_ids) as $index => $publication_id) {
            $values[] = "(:indices_id_{$index}, :publication_id_{$index}, :publication_status_{$index})";

            $params[":indices_id_{$index}"] = $indices_id;
            $params[":publication_id_{$index}"] = $publication_id;
            $params[":publication_status_{$index}"] = $publication_status;
        }

        $sql = "
            INSERT INTO publication_index (
                indices_id,
                publication_id,
                publication_index_status
            )
            VALUES " . implode(', ', $values) . "
            ON DUPLICATE KEY UPDATE
                publication_index_status = publication_index_status
        ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    public function getPublicationIndexById(int $publicationIndexId): ?array
    {
        $sql = "
        SELECT *
        FROM publication_index
        WHERE publication_index_id = :publication_index_id
    ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':publication_index_id' => $publicationIndexId
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result === false ? null : $result;
    }

    public function getMappingRevision(int $publicationIndexId): int
    {
        $sql = "
        SELECT mapping_revision
        FROM publication_index
        WHERE publication_index_id = :publication_index_id
    ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':publication_index_id' => $publicationIndexId
        ]);

        $revision = $stmt->fetchColumn();

        if ($revision === false) {
            throw new \RuntimeException(
                'Publication index not found.'
            );
        }

        return (int) $revision;
    }

    public function incrementMappingRevision(
        int $publicationIndexId
    ): int {
        if (!$this->dbc->inTransaction()) {
            throw new \RuntimeException(
                'Mapping revisions must be updated within a transaction.'
            );
        }

        $sql = "
        UPDATE publication_index
        SET
            mapping_revision = mapping_revision + 1,
            updated_date = CURRENT_TIMESTAMP(6)
        WHERE publication_index_id = :publication_index_id
    ";

        $stmt = $this->dbc->prepare($sql);
        $stmt->execute([
            ':publication_index_id' => $publicationIndexId
        ]);

        if ($stmt->rowCount() === 0) {
            throw new \RuntimeException(
                'Unable to update publication mapping revision.'
            );
        }

        $Clone = new PublicationIndexClone($this->dbc);
        $Clone->markOutOfSync($publicationIndexId);

        return $this->getMappingRevision($publicationIndexId);
    }


    public function getPublicationKeywordIds(
        int $publicationIndexId
    ): array {
        $sql = "
        SELECT DISTINCT publication_keyword_id
        FROM publication_indices_keyword_meta_link
        WHERE publication_index_id = :publication_index_id
          AND indices_keyword_meta_id = 0
        ORDER BY publication_keyword_id
    ";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([
            ':publication_index_id' => $publicationIndexId
        ]);

        return array_map(
            'intval',
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );
    }


    public function clonePublicationTracks(
        int $sourceId,
        int $destinationId
    ): bool {
        if ($sourceId === $destinationId) {
            throw new \InvalidArgumentException(
                'Cannot clone tracks to the source publication index.'
            );
        }

        if (!$this->dbc->inTransaction()) {
            throw new \RuntimeException(
                'Track cloning requires an active transaction.'
            );
        }

        $sql = "
        UPDATE publication_index AS destination

        INNER JOIN publication_index AS source
            ON source.publication_index_id = :source_id

        SET
            destination.tracks = source.tracks,
            destination.updated_date = CURRENT_TIMESTAMP(6)

        WHERE destination.publication_index_id = :destination_id
          AND destination.publication_id = source.publication_id
          AND NOT (destination.tracks <=> source.tracks)
    ";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([
            ':source_id' => $sourceId,
            ':destination_id' => $destinationId
        ]);

        return $stmt->rowCount() > 0;
    }





    public function synchronizePublicationKeywords(
        int $sourceId,
        int $destinationId
    ): array {
        if ($sourceId === $destinationId) {
            throw new \InvalidArgumentException(
                'Cannot synchronize a publication index with itself.'
            );
        }

        if (!$this->dbc->inTransaction()) {
            throw new \RuntimeException(
                'Keyword synchronization requires an active transaction.'
            );
        }

        $source = $this->getPublicationIndexById($sourceId);
        $destination = $this->getPublicationIndexById($destinationId);

        if (!$source || !$destination) {
            throw new \RuntimeException(
                'Source or destination publication index not found.'
            );
        }

        if ($source['publication_id'] !== $destination['publication_id']) {
            throw new \RuntimeException(
                'Source and destination must reference the same publication.'
            );
        }

        $sourceKeywords = $this->getPublicationKeywordIds($sourceId);

        $destinationKeywords = $this->getPublicationKeywordIds(
            $destinationId
        );

        $keywordsToAdd = array_values(
            array_diff($sourceKeywords, $destinationKeywords)
        );

        $keywordsToRemove = array_values(
            array_diff($destinationKeywords, $sourceKeywords)
        );

        $keywordsToKeep = array_values(
            array_intersect($sourceKeywords, $destinationKeywords)
        );

        $this->addKeywordLinks(
            $destinationId,
            $keywordsToAdd
        );

        foreach ($keywordsToRemove as $keywordId) {
            $this->deleteKeywordMappings(
                $destinationId,
                $keywordId
            );
        }

        if (
            $this->getPublicationKeywordIds($destinationId)
            !== $sourceKeywords
        ) {
            throw new \RuntimeException(
                'Publication keyword synchronization failed.'
            );
        }

        return [
            'added' => $keywordsToAdd,
            'removed' => $keywordsToRemove,
            'retained' => $keywordsToKeep,
            'changed' => (
                $keywordsToAdd !== []
                || $keywordsToRemove !== []
            )
        ];
    }


    private function lockMappingRecord(int $publicationIndexId): array
    {
        if (!$this->dbc->inTransaction()) {
            throw new \RuntimeException(
                'Mapping operations require an active transaction.'
            );
        }

        $sql = "
        SELECT
            publication_index_id,
            publication_id,
            indices_id,
            tracks,
            mapping_revision
        FROM publication_index
        WHERE publication_index_id = :publication_index_id
        FOR UPDATE
    ";

        $stmt = $this->dbc->prepare($sql);

        $stmt->execute([
            ':publication_index_id' => $publicationIndexId
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result === false) {
            throw new \RuntimeException(
                'Publication index not found.'
            );
        }

        return $result;
    }

    private function assertMappingEditable(
        int $publicationIndexId
    ): void {
        $Clone = new PublicationIndexClone($this->dbc);

        if ($Clone->isAttachedClone($publicationIndexId)) {
            throw new \RuntimeException(
                'This publication is an attached clone. '
                    . 'Detach it from its source before modifying '
                    . 'its tracks or keywords.',
                409
            );
        }
    }

    private function mappingTransaction(callable $callback): mixed
    {
        if ($this->dbc->inTransaction()) {
            return $callback();
        }

        return $this->transaction($callback, true);
    }

    public function lockPublicationIndexForUpdate(
        int $publicationIndexId
    ): array {
        return $this->lockMappingRecord($publicationIndexId);
    }
}
