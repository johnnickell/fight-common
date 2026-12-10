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
        $orderBy = $this->walkOrderByClause($selectStatement->orderByClause);
        $from = $this->walkFromClause($selectStatement->fromClause);
        $where = $this->walkWhereClause($selectStatement->whereClause);
        $totalColumn = $this->getConnection()->getDatabasePlatform()->quoteSingleIdentifier(self::TOTAL);
        $this->resultMapping->addScalarResult(self::TOTAL, self::TOTAL, Types::BIGINT);

        $offset = $this->walkInputParameter(new InputParameter(':'.self::OFFSET));
        $lastPosition = $this->walkInputParameter(new InputParameter(':'.self::LAST_POSITION));

        // A CTE name takes precedence over an unqualified table name, including inside Doctrine filters.
        $matchesRelation = 'audit_matches';
        for ($suffix = 1; stripos($from.$where, $matchesRelation) !== false; $suffix++) {
            $matchesRelation = 'audit_matches_'.$suffix;
        }

        // The aggregate always produces a row, even if the requested page has no entries.
        return sprintf(
            <<<'SQL'
            WITH %s AS (%s, ROW_NUMBER() OVER (%s) AS audit_position%s%s)
            SELECT audit_page.*, audit_totals.%s
            FROM (SELECT COUNT(*) AS %s FROM %s) audit_totals
            LEFT JOIN %s audit_page ON audit_position > %s AND audit_position <= %s
            ORDER BY audit_position
            SQL,
            $matchesRelation,
            $select,
            trim($orderBy),
            $from,
            $where,
            $totalColumn,
            $totalColumn,
            $matchesRelation,
            $matchesRelation,
            $offset,
            $lastPosition
        );
    }
}
