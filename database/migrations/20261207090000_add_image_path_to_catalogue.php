<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Optional artwork for a brand page and a plan card. The path is relative to
 * public_html (for example uploads/services/abc123.webp) so moving the app to a
 * new host does not break existing rows.
 */
final class AddImagePathToCatalogue extends AbstractMigration
{
    public function change(): void
    {
        $this->table('services')
            ->addColumn('image_path', 'string', ['limit' => 255, 'null' => true, 'after' => 'logo_mark'])
            ->update();

        $this->table('plans')
            ->addColumn('image_path', 'string', ['limit' => 255, 'null' => true, 'after' => 'badge'])
            ->update();
    }
}
