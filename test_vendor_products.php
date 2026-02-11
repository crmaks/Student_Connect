<?php
require_once 'config.php';

// Simulate login as vendor
session_start();
$_SESSION['user_id'] = 1; // Assume user ID 1 is a vendor

// Include vendor_dashboard.php functions
include 'vendor_dashboard.php';

// Test getVendorProducts function
$products = getVendorProducts(1);

echo "Vendor Products:\n";
while ($product = $products->fetch_assoc()) {
    echo "- ID: " . $product['id'] . ", Title: " . $product['title'] . ", Status: " . $product['status'] . "\n";
}
?>
