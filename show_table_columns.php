<?php
// Diagnostic script: shows columns for Objek_Pajak
// Usage: open http://localhost/Taxify/show_table_columns.php

include 'includes/db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

$table = 'Objek_Pajak';
$res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
if (!$res) {
    echo "Query failed: " . $conn->error . "\n";
    exit;
}

echo "Columns in $table:\n\n";
while ($row = $res->fetch_assoc()) {
    echo sprintf("%s\t%s\t%s\n", $row['Field'], $row['Type'], $row['Null']);
}

$res->free();

?>