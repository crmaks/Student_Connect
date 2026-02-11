<?php
require_once 'config.php';

// Simulate login as vendor
session_start();
$_SESSION['user_id'] = 1; // Assume user ID 1 is a vendor
$_SESSION['user_type'] = 'vendor';

// Test the list_product API
$_POST['title'] = 'Test Product';
$_POST['description'] = 'Test Description';
$_POST['price'] = '10.00';
$_POST['category'] = 'textbooks';
$_POST['delivery_option'] = 'pickup';

// Create a dummy image file for testing
$dummy_image_path = 'uploads/test.jpg';
if (!file_exists('uploads')) {
    mkdir('uploads');
}
file_put_contents($dummy_image_path, 'dummy image content');

// Simulate file upload
$_FILES['product_image'] = [
    'name' => 'test.jpg',
    'type' => 'image/jpeg',
    'tmp_name' => $dummy_image_path,
    'error' => 0,
    'size' => 1000
];

// Set the action
$_GET['action'] = 'list_product';

// Include api.php to test
include 'api.php';
?>
