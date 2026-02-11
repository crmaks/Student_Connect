<?php
require_once 'config.php';

// Simulate login as vendor
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['user_type'] = 'vendor';

// Test order management
include 'vendor_dashboard.php';

// First, let's create a test order
$conn = getDBConnection();

// Insert a test order
$stmt = $conn->prepare("
    INSERT INTO orders (buyer_id, seller_id, product_id, quantity, total_price, status)
    VALUES (2, 1, 1, 1, 10.00, 'pending')
");
$stmt->execute();
$order_id = $conn->insert_id;

echo "Created test order ID: $order_id\n";

// Test getVendorOrders
$orders = getVendorOrders(1);
echo "\nVendor Orders after creation:\n";
while ($order = $orders->fetch_assoc()) {
    echo "Order #" . $order['id'] . " - " . $order['title'] . " - $" . $order['total_price'] . " (" . $order['status'] . ")\n";
}

// Now test order status update (simulate confirmation)
$_POST['order_id'] = $order_id;
$_POST['status'] = 'confirmed';

// Simulate the API call for updating order status
$update_stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ? AND seller_id = ?");
$update_stmt->bind_param("sii", $_POST['status'], $_POST['order_id'], $_SESSION['user_id']);
$update_stmt->execute();

echo "\nOrder status updated to: " . $_POST['status'] . "\n";

// Test getVendorOrders again
$orders = getVendorOrders(1);
echo "\nVendor Orders after update:\n";
while ($order = $orders->fetch_assoc()) {
    echo "Order #" . $order['id'] . " - " . $order['title'] . " - $" . $order['total_price'] . " (" . $order['status'] . ")\n";
}

$conn->close();
?>
