<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * A single boolean cannot tell a temporary suspension from a deliberate block,
 * and the admin screen needs to explain both. The boolean stays the source of
 * truth for authentication (Auth only loads is_active = 1 rows); the status
 * column adds the human-readable reason and is always written in step with it.
 *
 * This migration is additive: it adds one column with a default and fills that
 * new column only. Existing names, emails, password hashes, roles, is_active
 * flags and timestamps are never modified.
 */
final class AddStatusToUsers extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('users')) {
            throw new RuntimeException(
                'Cannot add status: table "users" does not exist. Apply the earlier migrations first.'
            );
        }

        if (!$this->table('users')->hasColumn('status')) {
            $this->table('users')
                ->addColumn('status', 'enum', [
                    'values' => ['active', 'suspended', 'blocked'],
                    'default' => 'active',
                    'after' => 'is_active',
                ])
                ->addIndex(['status'], ['name' => 'users_status_index'])
                ->update();
        }

        // Existing disabled rows were created before the reason existed. Calling
        // them suspended is the safe default: an administrator can still activate
        // them, and no account is silently treated as a permanent block.
        // The "status = 'active'" clause means a re-run never overwrites a status
        // an administrator has already chosen.
        $this->execute("update users set status = 'suspended' where is_active = 0 and status = 'active'");
    }

    public function down(): void
    {
        if (!$this->hasTable('users') || !$this->table('users')->hasColumn('status')) {
            return;
        }

        $table = $this->table('users');

        if ($table->hasIndexByName('users_status_index')) {
            $table->removeIndexByName('users_status_index')->update();
            $table = $this->table('users');
        }

        $table->removeColumn('status')->update();
    }
}
