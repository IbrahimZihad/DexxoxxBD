<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * A single boolean cannot tell a temporary suspension from a deliberate block,
 * and the admin screen needs to explain both. The boolean stays the source of
 * truth for authentication (Auth only loads is_active = 1 rows); the status
 * column adds the human-readable reason and is always written in step with it.
 */
final class AddStatusToUsers extends AbstractMigration
{
    public function change(): void
    {
        $this->table('users')
            ->addColumn('status', 'enum', [
                'values' => ['active', 'suspended', 'blocked'],
                'default' => 'active',
                'after' => 'is_active',
            ])
            ->addIndex(['status'], ['name' => 'users_status_index'])
            ->update();

        // Existing disabled rows were created before the reason existed. Calling
        // them suspended is the safe default: an administrator can still activate
        // them, and no account is silently treated as a permanent block.
        $this->execute("update users set status = 'suspended' where is_active = 0");
    }
}
