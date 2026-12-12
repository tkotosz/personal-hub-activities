<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Transaction;
use Doctrine\DBAL\Connection;

final readonly class DbalTransaction implements Transaction
{
    public function __construct(private Connection $db)
    {
    }

    public function run(callable $change): mixed
    {
        return $this->db->transactional(static fn (): mixed => $change());
    }
}
