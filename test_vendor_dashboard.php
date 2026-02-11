<?php
require_once 'config.php';

// Simulate login as vendor
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['user_type'] = 'vendor';

// Test vendor dashboard functions
include 'vendor_dashboard.php';

// Test getVendorStats
$stats = getVendorStats(1);
echo "Vendor Stats:\n";
echo "Total Sales: $" . $stats['total_sales'] . "\n";
echo "Pending Orders: " . $stats['pending_orders'] . "\n";
echo "Product Views: " . $stats['product_views'] . "\n";
echo "Rating: " . $stats['rating'] . "/5\n\n";

// Test getVendorProducts
$products = getVendorProducts(1);
echo "Vendor Products:\n";
$count = 0;
while ($product = $products->fetch_assoc()) {
    $count++;
    echo "$count. " . $product['title'] . " - $" . $product['price'] . " (" . $product['status'] . ")\n";
}
echo "\nTotal products: $count\n\n";

// Test getVendorOrders
$orders = getVendorOrders(1);
echo "Vendor Orders:\n";
$order_count = 0;
while ($order = $orders->fetch_assoc()) {
    $order_count++;
    echo "$order_count. Order #" . $order['id'] . " - " . $order['title'] . " - $" . $order['total_price'] . " (" . $order['status'] . ")\n";
}
echo "\nTotal orders: $order_count\n";
?>
