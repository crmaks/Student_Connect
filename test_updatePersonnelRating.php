<?php
// Test script for updatePersonnelRating method
require_once 'config.php';
require_once 'delivery.php';

try {
    $deliverySystem = new DeliverySystem();

    // Assume a delivery ID exists for testing (replace with actual ID if known)
    $test_delivery_id = 1; // Change this to a valid delivery ID
    $test_rating = 4.5;
    $test_feedback = 'Good service';

    // Call rateDelivery which internally calls updatePersonnelRating
    $deliverySystem->rateDelivery($test_delivery_id, $test_rating, $test_feedback);

    echo "rateDelivery executed successfully for delivery ID $test_delivery_id.\n";

    // Optionally, check the updated rating (requires database access)
    // This is a basic check; in a real test, verify the average calculation
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT rating FROM delivery_personnel WHERE id = (SELECT assigned_to FROM deliveries WHERE id = ?)");
    $stmt->bind_param("i", $test_delivery_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        echo "Personnel rating updated to: " . $row['rating'] . "\n";
    } else {
        echo "No personnel found for the delivery.\n";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
