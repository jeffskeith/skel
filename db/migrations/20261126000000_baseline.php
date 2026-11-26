<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class Baseline extends AbstractMigration
{
    public function change(): void
    {
        // Record the starting version in Phinx history without creating application tables.
    }
}
