<?php
// config.php - Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'nust_student_connect');
define('SITE_URL', 'http://localhost/student_connect/');

// Start session
session_start();

// Database connection
function getDBConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    return $conn;
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Get current user info
function getCurrentUser() {
    if (isset($_SESSION['user_id'])) {
        $conn = getDBConnection();
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }
    return null;
}

// AI Integration function
function getAIResponse($query) {
    // Simple rule-based AI for demo
    $responses = [
        'print' => 'Printing services are available at the Library (Station 1-5), Computer Lab (Ground Floor), and Student Center. Black & White costs $0.10/page, Color $0.50/page.',
        'accommodation' => 'Student accommodation listings are verified by the NUST Housing Office. Always view properties in person before making payments. Recommended areas: Campus View, Student Village, and University Gardens.',
        'coins' => 'You can earn Grab Coins by: 1) Participating in chatrooms (10 coins/day), 2) Completing surveys (50-100 coins), 3) Marketplace transactions (5 coins/$ spent), 4) Referring friends (200 coins each).',
        'marketplace' => 'To sell items: Go to Marketplace → List an Item → Upload photos → Set price → Choose delivery/pickup option. Always meet in safe campus areas for transactions.',
        'chatroom' => 'Chatrooms are moderated by student volunteers. Please follow community guidelines: Be respectful, no spam, and keep conversations relevant to the room topic.',
        'vendor' => 'Vendors can register at the Vendor Portal. Requirements: Valid business license, NUST affiliation, and product/service relevant to students. Contact vendor@nustconnect.edu for details.',
        'default' => 'I\'m the NUST Student Connect AI assistant. I can help with: printing services, accommodation, Grab Coins, marketplace, chatrooms, and vendor information. What specific question do you have?'
    ];
    
    $query = strtolower($query);
    
    foreach ($responses as $key => $response) {
        if (strpos($query, $key) !== false) {
            return $response;
        }
    }
    
    return $responses['default'];
}
?>