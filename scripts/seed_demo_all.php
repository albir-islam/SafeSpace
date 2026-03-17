<?php
/**
 * CLI-only seeder for local/dev.
 * Seeds:
 * - Kids demo content (games + kids blogs + optional demo parent/kids account)
 * - Demo professionals (including kids-friendly professionals)
 *
 * Usage (macOS XAMPP):
 *   /Applications/XAMPP/xamppfiles/bin/php -d detect_unicode=0 ./scripts/seed_demo_all.php
 */

require_once __DIR__ . '/../config/config.php';

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

function cli_out(string $msg): void {
    echo $msg . PHP_EOL;
}

try {
    cli_out('Seeding demo data...');

    if (function_exists('ensure_kids_tables')) {
        ensure_kids_tables();
    }
    if (function_exists('seed_kids_demo_data_if_empty')) {
        seed_kids_demo_data_if_empty();
        cli_out('Kids demo data: OK');
    }

    if (function_exists('ensure_professionals_table')) {
        ensure_professionals_table();
    }
    if (function_exists('seed_professionals_demo_data_if_empty')) {
        seed_professionals_demo_data_if_empty();
        cli_out('Professionals demo data: OK');
    }

    cli_out('Done.');
} catch (Throwable $e) {
    cli_out('Seed failed: ' . $e->getMessage());
    exit(1);
}
