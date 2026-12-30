<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ClearProductionTestData extends Command
{
    protected $signature = 'production:clear-test-data
                            {--force : Omitir la confirmación interactiva}';

    protected $description = 'Eliminar datos operativos de prueba conservando usuarios, roles y permisos';

    private const PRESERVED_TABLES = [
        'migrations',
        'users',
        'roles',
        'permissions',
        'permission_role',
        'role_user',
    ];

    private const TABLES_TO_CLEAR = [
        'record_photos',
        'records',
        'field_report_columns',
        'field_reports',
        'device_activation_project',
        'project_user',
        'project_devices',
        'device_activations',
        'project_workers',
        'form_screen_buttons',
        'form_screen_options',
        'form_screens',
        'project_forms',
        'project_versions',
        'projects',
        'catalog_items',
        'catalogs',
        'devices',
        'workers',
        'personal_access_tokens',
        'password_reset_tokens',
        'sessions',
        'failed_jobs',
        'job_batches',
        'jobs',
        'cache_locks',
        'cache',
    ];

    private const DIRECTORIES_TO_CLEAR = [
        ['local', 'private/records'],
        ['local', 'published-images'],
        ['public', 'form-options'],
    ];

    public function handle(): int
    {
        $this->assertSupportedSchema();

        if (! $this->option('force')) {
            $this->warn('Este comando eliminará todos los proyectos, registros, catálogos, trabajadores, dispositivos, tokens, sesiones y archivos de prueba.');
            $this->warn('Se conservarán únicamente las cuentas de usuarios, roles, permisos y sus asignaciones.');

            if (! $this->confirm('¿Deseas continuar con la limpieza?', false)) {
                $this->info('Limpieza cancelada.');

                return self::SUCCESS;
            }
        }

        $deletedRows = $this->clearDatabaseData();
        $deletedFiles = $this->clearStoredFiles();

        $this->newLine();
        $this->info('Limpieza completada.');
        $this->line('Filas eliminadas: '.array_sum($deletedRows));
        $this->line('Archivos eliminados: '.$deletedFiles);
        $this->line('Usuarios, roles, permisos y asignaciones conservados.');

        return self::SUCCESS;
    }

    private function assertSupportedSchema(): void
    {
        $database = DB::connection()->getDatabaseName();

        if (! is_string($database) || trim($database) === '') {
            throw new RuntimeException('No se pudo determinar la base de datos activa para realizar la limpieza.');
        }

        $existingTables = Schema::getTableListing($database, false);
        $knownTables = array_merge(self::PRESERVED_TABLES, self::TABLES_TO_CLEAR);
        $unknownTables = array_values(array_diff($existingTables, $knownTables));

        if ($unknownTables !== []) {
            throw new RuntimeException(
                "La limpieza no continuó porque existen tablas no reconocidas en {$database}: ".implode(', ', $unknownTables)
                .'. Agrega estas tablas al comando antes de ejecutarlo.'
            );
        }

        $missingPreservedTables = array_values(array_diff(self::PRESERVED_TABLES, $existingTables));
        if ($missingPreservedTables !== []) {
            throw new RuntimeException(
                "La limpieza no continuó porque faltan tablas protegidas en {$database}: ".implode(', ', $missingPreservedTables)
            );
        }
    }

    /**
     * @return array<string, int>
     */
    private function clearDatabaseData(): array
    {
        return DB::transaction(function (): array {
            $deletedRows = [];

            foreach (self::TABLES_TO_CLEAR as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $deletedRows[$table] = DB::table($table)->delete();
            }

            DB::table('users')->update([
                'remember_token' => null,
                'last_synced_at' => null,
            ]);

            return $deletedRows;
        });
    }

    private function clearStoredFiles(): int
    {
        $deletedFiles = 0;

        foreach (self::DIRECTORIES_TO_CLEAR as [$disk, $directory]) {
            $deletedFiles += count(Storage::disk($disk)->allFiles($directory));

            if (! Storage::disk($disk)->deleteDirectory($directory)) {
                throw new RuntimeException(
                    "Los datos de la base se limpiaron, pero no se pudo eliminar el directorio {$directory} del disco {$disk}."
                );
            }
        }

        return $deletedFiles;
    }
}
