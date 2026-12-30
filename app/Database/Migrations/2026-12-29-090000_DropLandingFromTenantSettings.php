<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * La landing desapareció: la página pública es la reserva. `up()` borra los textos de portada
 * cargados; `down()` repone las columnas vacías.
 */
class DropLandingFromTenantSettings extends Migration
{
    private const COLUMNS = [
        'landing_enabled' => "tinyint(1) NOT NULL DEFAULT 1 AFTER `opening_hours`",
        'hero_title'      => "varchar(255) DEFAULT NULL AFTER `landing_enabled`",
        'hero_subtitle'   => "varchar(255) DEFAULT NULL AFTER `hero_title`",
    ];

    public function up()
    {
        foreach (array_keys(self::COLUMNS) as $column) {
            if ($this->columnExists($column)) {
                $this->db->query("ALTER TABLE `tenant_settings` DROP COLUMN `{$column}`");
            }
        }
    }

    public function down()
    {
        foreach (self::COLUMNS as $column => $definition) {
            if (! $this->columnExists($column)) {
                $this->db->query("ALTER TABLE `tenant_settings` ADD COLUMN `{$column}` {$definition}");
            }
        }
    }

    private function columnExists(string $column): bool
    {
        return $this->db->query("SHOW COLUMNS FROM `tenant_settings` LIKE ?", [$column])->getNumRows() > 0;
    }
}
