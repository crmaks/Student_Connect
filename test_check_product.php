<?php
require_once 'config.php';

$conn = getDBConnection();

// Check if the test product was added
$stmt = $conn->prepare("SELECT * FROM marketplace_products WHERE title = 'Test Product' ORDER BY id DESC LIMIT 1");
$stmt->execute();
$result = $stmt->get_result();

if ($product = $result->fetch_assoc()) {
    echo "Product successfully added:\n";
    echo "ID: " . $product['id'] . "\n";
    echo "Title: " . $product['title'] . "\n";
    echo "Description: " . $product['description'] . "\n";
    echo "Price: $" . $product['price'] . "\n";
    echo "Category: " . $product['category'] . "\n";
    echo "Delivery Option: " . $product['delivery_option'] . "\n";
    echo "Status: " . $product['status'] . "\n";
    echo "Image Path: " . $product['image_path'] . "\n";
} else {
    echo "Product was not found in database\n";
}

$conn->close();
?>
