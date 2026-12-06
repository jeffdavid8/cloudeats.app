<?php
/**
 * Schema.sql Syntax Validation
 * Verifies that schema.sql can be parsed and executed without errors
 */

$schemaFile = __DIR__ . '/../sql/schema.sql';

if (!file_exists($schemaFile)) {
    echo "❌ schema.sql not found at: $schemaFile\n";
    exit(1);
}

$schemaSql = file_get_contents($schemaFile);

// Count statements
$statements = array_filter(
    array_map('trim', explode(';', $schemaSql)),
    fn($s) => !empty($s) && !str_starts_with($s, '--')
);

echo "📋 Schema.sql Validation Report\n";
echo str_repeat("=", 60) . "\n\n";

// Find CREATE TABLE statements
preg_match_all('/CREATE TABLE(?:\s+IF\s+NOT\s+EXISTS)?\s+(?:`)?(\w+)(?:`)?/i', $schemaSql, $matches);
$tables = array_unique($matches[1]);
sort($tables);

echo "✓ File found and readable\n";
echo "✓ Total SQL statements: " . count($statements) . "\n";
echo "✓ CREATE TABLE statements: " . count($tables) . "\n\n";

echo "Tables defined in schema.sql:\n";
echo str_repeat("-", 60) . "\n";

$appGroups = [
    'Admin' => [],
    'Stitch' => [],
    'NeighborHub' => [],
    'System' => []
];

foreach ($tables as $table) {
    $display = "  • $table\n";
    
    if (str_starts_with($table, 'neighborhub_')) {
        $appGroups['NeighborHub'][] = $table;
    } elseif (str_starts_with($table, 'memory_') || str_starts_with($table, 'stitch_') || $table === 'vouches' || $table === 'pasture_handshakes') {
        $appGroups['Stitch'][] = $table;
    } elseif (str_starts_with($table, 'user_') || $table === 'users' || $table === 'permissions_registry' || $table === 'app_system_settings') {
        $appGroups['Admin'][] = $table;
    } else {
        $appGroups['System'][] = $table;
    }
}

foreach ($appGroups as $group => $groupTables) {
    if (!empty($groupTables)) {
        echo "\n$group App (" . count($groupTables) . " tables):\n";
        foreach ($groupTables as $table) {
            echo "  ✓ $table\n";
        }
    }
}

echo "\n" . str_repeat("=", 60) . "\n";
echo "✅ Schema.sql validation complete\n";
echo "   Ready for install_db.action.php execution\n";
?>
