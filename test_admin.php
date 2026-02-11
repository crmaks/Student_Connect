<?php
require_once 'config.php';
require_once 'admin.php';

try {
    echo "Testing AdminSystem class...\n";

    $admin = new AdminSystem();
    echo "AdminSystem instantiated successfully.\n";

    $stats = $admin->getSystemStats();
    echo "System stats retrieved: " . json_encode($stats) . "\n";

    $profiles = $admin->getUserProfiles(1, 5);
    echo "User profiles retrieved: " . $profiles->num_rows . " profiles\n";

    if ($profiles->num_rows > 0) {
        $profile = $profiles->fetch_assoc();
        echo "First profile: " . $profile['full_name'] . " (" . $profile['email'] . ")\n";

        $detailed_profile = $admin->getUserProfile($profile['id']);
        echo "Detailed profile retrieved for user ID " . $profile['id'] . "\n";
    }

    echo "Testing render functions...\n";
    $dashboard_html = renderAdminDashboard();
    echo "Admin dashboard rendered successfully (length: " . strlen($dashboard_html) . " chars)\n";

    $profiles_html = renderUserProfiles();
    echo "User profiles list rendered successfully (length: " . strlen($profiles_html) . " chars)\n";

    echo "All tests passed!\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "Stack trace: " . $e->getTraceAsString() . "\n";
}
?>
