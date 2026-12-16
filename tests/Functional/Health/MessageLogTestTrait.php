<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPunchoutCxmlPlugin\Functional\Health;

use Doctrine\DBAL\Connection;

/**
 * Rows of the message log written with plain SQL, in a transaction rolled back after each test. The id is left to the
 * database (sequence or auto increment): the same statements run on MySQL, MariaDB and PostgreSQL.
 */
trait MessageLogTestTrait
{
    private function connection(): Connection
    {
        $connection = self::getContainer()->get('database_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function emptyTheLogInATransaction(): void
    {
        $this->connection()->beginTransaction();
        $this->connection()->executeStatement('DELETE FROM tmonier_punchout_message_log');
    }

    private function rollBackTheLog(): void
    {
        while ($this->connection()->isTransactionActive()) {
            $this->connection()->rollBack();
        }
    }

    private function log(int $status, string $createdAt, int $times = 1): void
    {
        for ($i = 0; $i < $times; ++$i) {
            $this->connection()->executeStatement(
                'INSERT INTO tmonier_punchout_message_log (direction, protocol, message_type, payload_id, status, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                ['in', 'cxml', 'PunchOutSetupRequest', 'health-' . $i, $status, $createdAt],
            );
        }
    }
}
