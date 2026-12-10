<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Repository\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\AST\InputParameter;
use Doctrine\ORM\Query\AST\SelectStatement;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\ParserResult;
use Doctrine\ORM\Query\ResultSetMapping;
use Doctrine\ORM\Query\SqlOutputWalker;

/**
 * Class AuditPageSqlWalker
 *
 * @internal
 * @phpstan-import-type QueryComponent from Parser
 */
final class AuditPageSqlWalker extends SqlOutputWalker
{
    public const string OFFSET = 'auditPageOffset';
    public const string LAST_POSITION = 'auditPageLastPosition';
    public const string TOTAL = 'audit_total';

    private readonly ResultSetMapping $resultMapping;

    /**
     * Constructs AuditPageSqlWalker
     *
     * @phpstan-param array<string, QueryComponent> $queryComponents
     */
    public function __construct(Query $query, ParserResult $parserResult, array $queryComponents)
    {
        $this->resultMapping = $parserResult->getResultSetMapping();
        parent::__construct($query, $parserResult, $queryComponents);
    }

    /**
     * Builds one audit page with its total from the same statement
     */
    protected function createSqlForFinalizer(SelectStatement $selectStatement): string
    {
        $select = $this->walkSelectClause($selectStatement->selectClause);
        $orderBy = trim($this->walkOrderByClause($selectStatement->orderByClause));
        $from = $this->walkFromClause($selectStatement->fromClause);
        $where = $this->walkWhereClause($selectStatement->whereClause);

        $ormAliases = array_change_key_case(
            $this->resultMapping->columnOwnerMap + $this->resultMapping->scalarMappings
        );
        $totalAlias = $this->unusedColumnAlias(self::TOTAL, $ormAliases);
        $positionAlias = $this->unusedColumnAlias('audit_position', $ormAliases);
        $platform = $this->getConnection()->getDatabasePlatform();
        $totalColumn = $platform->quoteSingleIdentifier($totalAlias);
        $positionColumn = $platform->quoteSingleIdentifier($positionAlias);
        $this->resultMapping->addScalarResult($totalAlias, self::TOTAL, Types::BIGINT);

        $offset = $this->walkInputParameter(new InputParameter(':'.self::OFFSET));
        $lastPosition = $this->walkInputParameter(new InputParameter(':'.self::LAST_POSITION));

        // A CTE name takes precedence over an unqualified table name, including inside Doctrine filters.
        $matchesRelation = 'audit_matches';
        for ($suffix = 1; stripos($from.$where, $matchesRelation) !== false; $suffix++) {
            $matchesRelation = 'audit_matches_'.$suffix;
        }

        // The aggregate always produces a row, even if the requested page has no entries.
        return <<<SQL
            WITH {$matchesRelation} AS ({$select}, ROW_NUMBER() OVER ({$orderBy}) AS {$positionColumn}{$from}{$where})
            SELECT audit_page.*, audit_totals.{$totalColumn}
            FROM (SELECT COUNT(*) AS {$totalColumn} FROM {$matchesRelation}) audit_totals
            LEFT JOIN {$matchesRelation} audit_page
                ON audit_page.{$positionColumn} > {$offset} AND audit_page.{$positionColumn} <= {$lastPosition}
            ORDER BY audit_page.{$positionColumn}
            SQL;
    }

    /**
     * Returns an internal column alias absent from Doctrine's case-folded result labels
     *
     * @phpstan-param array<string, string|int> $ormAliases
     */
    private function unusedColumnAlias(string $baseAlias, array $ormAliases): string
    {
        $alias = $baseAlias;
        for ($suffix = 1; isset($ormAliases[$alias]); $suffix++) {
            $alias = $baseAlias.'_'.$suffix;
        }

        return $alias;
    }
}
