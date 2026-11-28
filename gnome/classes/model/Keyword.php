<?php

namespace gnome\classes\model;

use gnome\classes\DBConnection as DBConnection;
use gnome\classes\Paginator as Paginator;

use PDO;

class Keyword extends DBConnection
{

    protected $table = 'publication_keyword';
    protected $tableIgnore = 'publication_keyword_ignore';

    /**
     * $keywords array string[]
     * loops through a keywords array and checks if the words are on ignore list
     * returns the words NOT in the ignore db table
     * */
    public function checkKeywords(array $keywords): array
    {
        $sql = "
        SELECT 1
        FROM publication_keyword_ignore
        WHERE keyword_ignore = :keyword_ignore
        LIMIT 1
    ";

        $stmt = $this->dbc->prepare($sql);

        if ($stmt === false) {
            throw new \RuntimeException(
                'Unable to prepare keyword ignore query.'
            );
        }

        $filteredKeywords = [];

        foreach ($keywords as $value) {

            if (!is_string($value)) {
                throw new \InvalidArgumentException(
                    'Each keyword must be a string.'
                );
            }

            $keyword = trim($value);

            if ($keyword === '') {
                continue;
            }

            if (!$stmt->execute([
                ':keyword_ignore' => $keyword
            ])) {
                throw new \RuntimeException(
                    'Unable to check keyword ignore list.'
                );
            }

            if ($stmt->fetchColumn() === false) {
                $filteredKeywords[] = $keyword;
            }

            $stmt->closeCursor();
        }

        return array_values(array_unique($filteredKeywords));
    }

    /**
     * @args $keyWordsStr comma sepretated wordsstring
     * @return $keywordIds[] int
     */
    public function saveKeywordsGetIds($keyWordsStr): array
    {
        if (!is_string($keyWordsStr)) {
            throw new \InvalidArgumentException(
                'Keywords must be provided as a string.'
            );
        }

        $keywords = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'trim',
                        explode(',', $keyWordsStr)
                    ),
                    static fn($keyword) => $keyword !== ''
                )
            )
        );

        if ($keywords === []) {
            return [];
        }

        foreach ($keywords as $keyword) {
            if (
                !mb_check_encoding($keyword, 'UTF-8') ||
                mb_strlen($keyword, 'UTF-8') > 240
            ) {
                throw new \InvalidArgumentException(
                    'Keywords must contain valid UTF-8 text '
                        . 'and cannot exceed 240 characters.'
                );
            }
        }

        $sql = "
        INSERT INTO publication_keyword (
            keyword
        )
        VALUES (
            :keyword
        )
        ON DUPLICATE KEY UPDATE
            publication_keyword_id =
                LAST_INSERT_ID(publication_keyword_id)
    ";

        $stmt = $this->dbc->prepare($sql);

        if ($stmt === false) {
            throw new \RuntimeException(
                'Unable to prepare keyword insert query.'
            );
        }

        $keywordIds = [];

        foreach ($keywords as $keyword) {

            if (!$stmt->execute([
                ':keyword' => $keyword
            ])) {
                throw new \RuntimeException(
                    'Unable to save keyword: ' . $keyword
                );
            }

            $keywordId = (int) $this->dbc->lastInsertId();

            if ($keywordId <= 0) {
                throw new \RuntimeException(
                    'Unable to retrieve keyword ID for: ' . $keyword
                );
            }

            $keywordIds[] = $keywordId;
        }

        return array_values(array_unique($keywordIds));
    }
    // letter is already scrubbed
    public function getIgnoreKeywords($letter = 'a')
    {
        return $this->getKeywordsByPrefix($letter, true);
    }

    public function getUsedKeywords($letter = 'a')
    {
        return $this->getKeywordsByPrefix($letter, false);
    }

    private function getKeywordsByPrefix(
        string $letter,
        bool $ignored
    ): array {
        $table = $ignored
            ? $this->tableIgnore
            : $this->table;

        $keywordColumn = $ignored
            ? 'keyword_ignore'
            : 'keyword';

        $idColumn = $ignored
            ? 'publication_keyword_ignore_id'
            : 'publication_keyword_id';

        $params = [
            ':prefix' => $letter . '%'
        ];

        $countSql = "
        SELECT COUNT(*)
        FROM {$table}
        WHERE {$keywordColumn} LIKE :prefix
    ";

        $countStmt = $this->dbc->prepare($countSql);

        if ($countStmt === false || !$countStmt->execute($params)) {
            throw new \RuntimeException(
                'Unable to count keywords.'
            );
        }

        $count = (int) $countStmt->fetchColumn();

        $countStmt->closeCursor();

        $pages = new Paginator($count, 1);

        $limitStart = max(0, (int) $pages->limit_start);
        $limitEnd = max(0, (int) $pages->limit_end);

        $sql = "
        SELECT
            {$idColumn} AS keyword_id,
            {$keywordColumn} AS keyword
        FROM {$table}
        WHERE {$keywordColumn} LIKE :prefix
        ORDER BY {$keywordColumn} ASC
        LIMIT {$limitStart}, {$limitEnd}
    ";

        $stmt = $this->dbc->prepare($sql);

        if ($stmt === false || !$stmt->execute($params)) {
            throw new \RuntimeException(
                'Unable to retrieve keywords.'
            );
        }

        return [
            $stmt->fetchAll(PDO::FETCH_ASSOC),
            $pages
        ];
    }
}
