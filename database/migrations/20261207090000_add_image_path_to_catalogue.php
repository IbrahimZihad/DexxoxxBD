<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Optional artwork for a brand page and a plan card. The path is relative to
 * public_html (for example uploads/services/abc123.webp) so moving the app to a
 * new host does not break existing rows.
 *
 * This migration is additive: it only adds a nullable column and never reads,
 * updates or deletes an existing row. The hasColumn() guard makes a re-run (for
 * example after an interrupted deployment) safe.
 */
final class AddImagePathToCatalogue extends AbstractMigration
{
    public function up(): void
    {
        $this->addImageColumn('services', 'logo_mark');
        $this->addImageColumn('plans', 'badge');
    }

    public function down(): void
    {
        foreach (['services', 'plans'] as $tableName) {
            if ($this->hasTable($tableName) && $this->table($tableName)->hasColumn('image_path')) {
                $this->table($tableName)->removeColumn('image_path')->update();
            }
        }
    }

    private function addImageColumn(string $tableName, string $after): void
    {
        if (!$this->hasTable($tableName)) {
            throw new RuntimeException(
                'Cannot add image_path: table "' . $tableName . '" does not exist. '
                . 'Apply the earlier migrations first.'
            );
        }

        if ($this->table($tableName)->hasColumn('image_path')) {
            return;
        }

        $this->table($tableName)
            ->addColumn('image_path', 'string', ['limit' => 255, 'null' => true, 'after' => $after])
            ->update();
    }
}
