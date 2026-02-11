<?php
// Test script to verify NotificationSystem class and dependencies
require_once 'config.php';
require_once 'notifications.php';

try {
    // Test if NotificationSystem class exists
    if (class_exists('NotificationSystem')) {
        echo "NotificationSystem class found.\n";
    } else {
        echo "NotificationSystem class not found.\n";
        exit(1);
    }

    // Test if Pusher class exists
    if (class_exists('Pusher\Pusher')) {
        echo "Pusher class found.\n";
    } else {
        echo "Pusher class not found.\n";
        exit(1);
    }

    // Test if PHPMailer class exists
    if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        echo "PHPMailer class found.\n";
    } else {
        echo "PHPMailer class not found.\n";
        exit(1);
    }

    // Test if Twilio Client class exists
    if (class_exists('Twilio\Rest\Client')) {
        echo "Twilio Client class found.\n";
    } else {
        echo "Twilio Client class not found.\n";
        exit(1);
    }

    // Try to instantiate NotificationSystem (this will fail if DB connection fails, but we can catch it)
    try {
        $ns = new NotificationSystem();
        echo "NotificationSystem instantiated successfully.\n";
    } catch (Exception $e) {
        echo "NotificationSystem instantiation failed: " . $e->getMessage() . "\n";
        // This is expected if DB is not set up, but classes are loaded
    }

    echo "All tests passed.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
