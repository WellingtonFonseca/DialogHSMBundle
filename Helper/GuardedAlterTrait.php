<?php

declare(strict_types=1);

namespace MauticPlugin\DialogHSMBundle\Helper;

/**
 * MySQL 8 does not support "ADD COLUMN/INDEX IF NOT EXISTS" (MariaDB only).
 * addSqlGuarded() takes the MariaDB-style ALTER TABLE, checks information_schema
 * for each ADD COLUMN / ADD [UNIQUE] INDEX clause and queues a plain ALTER with
 * only the missing ones. Works on MySQL and MariaDB; stays idempotent.
 */
trait GuardedAlterTrait
{
    protected function addSqlGuarded(string $sql): void
    {
        if (!preg_match('/^\s*ALTER\s+TABLE\s+`([^`]+)`\s*(.+)$/is', $sql, $m)) {
            $this->addSql($sql);

            return;
        }

        $table   = $m[1];
        $clauses = preg_split('/,\s*(?=ADD\s)/i', trim($m[2]));
        $keep    = [];

        foreach ($clauses as $clause) {
            $clause = trim($clause);

            if (preg_match('/^ADD\s+(?:UNIQUE\s+)?(COLUMN|INDEX)\s+IF\s+NOT\s+EXISTS\s+`([^`]+)`/i', $clause, $c)) {
                if ($this->guardedTargetExists($table, strtoupper($c[1]), $c[2])) {
                    continue;
                }
                $clause = preg_replace('/\s+IF\s+NOT\s+EXISTS/i', '', $clause, 1);
            }

            $keep[] = $clause;
        }

        if ([] !== $keep) {
            $this->addSql(sprintf('ALTER TABLE `%s` %s', $table, implode(', ', $keep)));
        }
    }

    private function guardedTargetExists(string $table, string $kind, string $name): bool
    {
        $sql = 'COLUMN' === $kind
            ? 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
            : 'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?';

        return (int) $this->entityManager->getConnection()->fetchOne($sql, [$table, $name]) > 0;
    }
}
