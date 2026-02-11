<?php
require_once 'config.php';

try {
    $conn = getDBConnection();
    echo "Database connection successful!\n";

    // Test a simple query
    $result = $conn->query("SHOW TABLES");
    echo "Tables found: " . $result->num_rows . "\n";

    while ($row = $result->fetch_row()) {
        echo "- " . $row[0] . "\n";
    }

    $conn->close();
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
