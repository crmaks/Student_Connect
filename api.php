<?php
// api.php - API endpoints for AJAX calls
require_once 'config.php';
require_once 'admin.php';
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'send_message':
        if (isLoggedIn()) {
            $conn = getDBConnection();
            $user_id = $_SESSION['user_id'];
            $room_id = $_POST['room_id'];
            $message = $_POST['message'];
            
            $stmt = $conn->prepare("INSERT INTO chat_messages (room_id, user_id, message) VALUES (?, ?, ?)");
            $stmt->bind_param("iis", $room_id, $user_id, $message);
            
            if ($stmt->execute()) {
                // Award coins for participation
                awardCoins($user_id, 'chat_participation', 10);
                
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => $conn->error]);
            }
        }
        break;
        
    case 'get_messages':
        $room_id = $_GET['room_id'];
        $last_id = $_GET['last_id'] ?? 0;
        
        $conn = getDBConnection();
        $stmt = $conn->prepare("
            SELECT cm.*, u.full_name, u.profile_pic 
            FROM chat_messages cm 
            JOIN users u ON cm.user_id = u.id 
            WHERE cm.room_id = ? AND cm.id > ? 
            ORDER BY cm.created_at ASC 
            LIMIT 50
        ");
        $stmt->bind_param("ii", $room_id, $last_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $messages = [];
        while ($row = $result->fetch_assoc()) {
            $messages[] = $row;
        }
        
        echo json_encode($messages);
        break;
        
    case 'list_product':
        if (isLoggedIn()) {
            $conn = getDBConnection();
            $user_id = $_SESSION['user_id'];
            
            $title = $_POST['title'];
            $description = $_POST['description'];
            $price = $_POST['price'];
            $category = $_POST['category'];
            $delivery_option = $_POST['delivery_option'];
            
            // Handle file upload
            $image_path = '';
            if (isset($_FILES['product_image'])) {
                $target_dir = "uploads/products/";
                $image_path = $target_dir . time() . '_' . basename($_FILES['product_image']['name']);
                move_uploaded_file($_FILES['product_image']['tmp_name'], $image_path);
            }
            
            $stmt = $conn->prepare("
                INSERT INTO marketplace_products 
                (user_id, title, description, price, category, image_path, delivery_option, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, 'active')
            ");
            $stmt->bind_param("issdsss", $user_id, $title, $description, $price, $category, $image_path, $delivery_option);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Product listed successfully']);
            } else {
                echo json_encode(['success' => false, 'error' => $conn->error]);
            }
        }
        break;
        
    case 'get_accommodations':
        $conn = getDBConnection();
        $filters = [];
        $params = [];
        $types = "";
        
        if (isset($_GET['min_price'])) {
            $filters[] = "price >= ?";
            $params[] = $_GET['min_price'];
            $types .= "d";
        }
        
        if (isset($_GET['max_price'])) {
            $filters[] = "price <= ?";
            $params[] = $_GET['max_price'];
            $types .= "d";
        }
        
        if (isset($_GET['type'])) {
            $filters[] = "type = ?";
            $params[] = $_GET['type'];
            $types .= "s";
        }
        
        $where_clause = $filters ? "WHERE " . implode(" AND ", $filters) : "";
        
        $query = "SELECT * FROM accommodations $where_clause ORDER BY created_at DESC LIMIT 20";
        $stmt = $conn->prepare($query);
        
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $accommodations = [];
        while ($row = $result->fetch_assoc()) {
            $accommodations[] = $row;
        }
        
        echo json_encode($accommodations);
        break;
        
    case 'submit_print_job':
        if (isLoggedIn()) {
            $conn = getDBConnection();
            $user_id = $_SESSION['user_id'];
            
            $file_path = '';
            if (isset($_FILES['print_file'])) {
                $target_dir = "uploads/print_jobs/";
                $file_path = $target_dir . time() . '_' . basename($_FILES['print_file']['name']);
                move_uploaded_file($_FILES['print_file']['tmp_name'], $file_path);
            }
            
            $print_type = $_POST['print_type'];
            $copies = $_POST['copies'];
            $paper_size = $_POST['paper_size'];
            $color_option = $_POST['color_option'];
            
            // Calculate cost
            $cost = calculatePrintCost($print_type, $copies, $paper_size, $color_option);
            
            $stmt = $conn->prepare("
                INSERT INTO print_jobs 
                (user_id, file_path, print_type, copies, paper_size, color_option, cost, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
            ");
            $stmt->bind_param("ississd", $user_id, $file_path, $print_type, $copies, $paper_size, $color_option, $cost);
            
            if ($stmt->execute()) {
                // Deduct from user's print balance or coins
                updateUserBalance($user_id, -$cost);
                
                echo json_encode([
                    'success' => true, 
                    'message' => 'Print job submitted successfully',
                    'job_id' => $conn->insert_id,
                    'cost' => $cost
                ]);
            } else {
                echo json_encode(['success' => false, 'error' => $conn->error]);
            }
        }
        break;
        
    case 'award_coins':
        if (isLoggedIn()) {
            $user_id = $_SESSION['user_id'];
            $activity = $_POST['activity'];
            
            $coins = awardCoins($user_id, $activity);
            
            echo json_encode([
                'success' => true,
                'coins_awarded' => $coins,
                'total_coins' => getUserCoins($user_id)
            ]);
        }
        break;
        
    case 'ai_query':
        $query = $_POST['query'];
        $response = getAIResponse($query);

        echo json_encode([
            'success' => true,
            'response' => $response
        ]);
        break;

    case 'get_user_profile':
        $user_id = $_GET['user_id'];
        $admin = new AdminSystem();
        $profile = $admin->getUserProfile($user_id);

        if ($profile) {
            $html = renderUserProfileDetails($user_id);
            echo json_encode([
                'success' => true,
                'html' => $html
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'error' => 'User not found'
            ]);
        }
        break;

    case 'update_profile':
        if (isLoggedIn()) {
            $conn = getDBConnection();
            $user_id = $_SESSION['user_id'];

            $full_name = trim($_POST['full_name']);
            $phone = trim($_POST['phone']);
            $faculty = trim($_POST['faculty']);
            $year_of_study = trim($_POST['year_of_study']);
            $bio = trim($_POST['bio']);

            // Validate required fields
            if (empty($full_name)) {
                echo json_encode(['success' => false, 'error' => 'Full name is required']);
                break;
            }

            // Handle profile picture upload
            $profile_pic = null;
            if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
                $target_dir = "uploads/";
                $file_extension = strtolower(pathinfo($_FILES['profile_pic']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];

                if (in_array($file_extension, $allowed_extensions)) {
                    $new_filename = "profile_" . $user_id . "_" . time() . "." . $file_extension;
                    $target_file = $target_dir . $new_filename;

                    if (move_uploaded_file($_FILES['profile_pic']['tmp_name'], $target_file)) {
                        $profile_pic = $new_filename;
                    }
                }
            }

            // Update user profile
            $stmt = $conn->prepare("
                UPDATE users
                SET full_name = ?, phone = ?, faculty = ?, year_of_study = ?, bio = ?
                " . ($profile_pic ? ", profile_pic = ?" : "") . "
                WHERE id = ?
            ");

            if ($profile_pic) {
                $stmt->bind_param("ssssssi", $full_name, $phone, $faculty, $year_of_study, $bio, $profile_pic, $user_id);
            } else {
                $stmt->bind_param("sssssi", $full_name, $phone, $faculty, $year_of_study, $bio, $user_id);
            }

            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Profile updated successfully']);
            } else {
                echo json_encode(['success' => false, 'error' => $conn->error]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Not logged in']);
        }
        break;

    case 'change_password':
        if (isLoggedIn()) {
            $conn = getDBConnection();
            $user_id = $_SESSION['user_id'];

            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];

            // Validate input
            if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                echo json_encode(['success' => false, 'error' => 'All password fields are required']);
                break;
            }

            if ($new_password !== $confirm_password) {
                echo json_encode(['success' => false, 'error' => 'New passwords do not match']);
                break;
            }

            if (strlen($new_password) < 6) {
                echo json_encode(['success' => false, 'error' => 'New password must be at least 6 characters']);
                break;
            }

            // Get current user data
            $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();

            if (!$user || !password_verify($current_password, $user['password'])) {
                echo json_encode(['success' => false, 'error' => 'Current password is incorrect']);
                break;
            }

            // Hash new password
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            // Update password
            $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $update_stmt->bind_param("si", $hashed_password, $user_id);

            if ($update_stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Password changed successfully']);
            } else {
                echo json_encode(['success' => false, 'error' => $conn->error]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Not logged in']);
        }
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
}

function awardCoins($user_id, $activity, $custom_amount = null) {
    $conn = getDBConnection();
    
    $coin_values = [
        'chat_participation' => 10,
        'survey_completed' => 50,
        'product_purchased' => 5, // per dollar
        'product_sold' => 10,
        'accommodation_listed' => 20,
        'daily_login' => 5,
        'referral' => 200
    ];
    
    $coins = $custom_amount ?? $coin_values[$activity] ?? 0;
    
    if ($coins > 0) {
        // Check if already awarded today for daily activities
        if (in_array($activity, ['chat_participation', 'daily_login'])) {
            $today = date('Y-m-d');
            $check_stmt = $conn->prepare("
                SELECT id FROM coin_transactions 
                WHERE user_id = ? AND activity = ? AND DATE(created_at) = ?
                LIMIT 1
            ");
            $check_stmt->bind_param("iss", $user_id, $activity, $today);
            $check_stmt->execute();
            
            if ($check_stmt->get_result()->num_rows > 0) {
                return 0; // Already awarded today
            }
        }
        
        $stmt = $conn->prepare("
            INSERT INTO coin_transactions (user_id, activity, coins) 
            VALUES (?, ?, ?)
        ");
        $stmt->bind_param("isi", $user_id, $activity, $coins);
        $stmt->execute();
        
        return $coins;
    }
    
    return 0;
}

function calculatePrintCost($type, $copies, $size, $color) {
    $base_costs = [
        'document' => 0.10,
        'photo' => 0.50,
        'poster' => 5.00,
        'thesis' => 15.00
    ];

    $cost = $base_costs[$type] ?? 0.10;

    if ($color === 'color' && $type !== 'photo') {
        $cost *= 5; // Color costs 5x more
    }

    if ($size === 'A3' && $type === 'document') {
        $cost *= 2;
    }

    return $cost * $copies;
}

function updateUserBalance($user_id, $amount) {
    $conn = getDBConnection();

    // For now, just deduct from coins if it's a negative amount
    if ($amount < 0) {
        $stmt = $conn->prepare("
            UPDATE users
            SET coins = GREATEST(0, coins + ?)
            WHERE id = ?
        ");
        $stmt->bind_param("di", $amount, $user_id);
        $stmt->execute();
    }
}

function getUserCoins($user_id) {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT coins FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    return $result['coins'] ?? 0;
}

// Render detailed user profile
function renderUserProfileDetails($user_id) {
    $admin = new AdminSystem();
    $profile = $admin->getUserProfile($user_id);

    if (!$profile) {
        return "<p>User not found.</p>";
    }

    $profile_pic = $profile['profile_pic'] ?: 'default-avatar.png';
    $user_type = $profile['is_vendor'] ? 'Vendor' : 'Student';
    $last_login = $profile['last_login'] ? date('M d, Y H:i', strtotime($profile['last_login'])) : 'Never';
    $avg_rating = $profile['avg_rating'] ? number_format($profile['avg_rating'], 1) : 'N/A';

    return "
    <div class=\"user-profile-details\">
        <div class=\"profile-header-large\">
            <img src=\"uploads/{$profile_pic}\" alt=\"Profile Picture\" class=\"profile-avatar-large\">
            <div class=\"profile-info-large\">
                <h3>{$profile['full_name']}</h3>
                <p class=\"user-type-large\">{$user_type}</p>
                <p class=\"email\">{$profile['email']}</p>
                <p class=\"student-id\">Student ID: {$profile['student_id']}</p>
            </div>
        </div>

        <div class=\"profile-details-grid\">
            <div class=\"detail-section\">
                <h4>Basic Information</h4>
                <div class=\"detail-item\">
                    <label>Phone:</label>
                    <span>{$profile['phone']}</span>
                </div>
                <div class=\"detail-item\">
                    <label>Faculty:</label>
                    <span>{$profile['faculty']}</span>
                </div>
                <div class=\"detail-item\">
                    <label>Year of Study:</label>
                    <span>{$profile['year_of_study']}</span>
                </div>
                <div class=\"detail-item\">
                    <label>Joined:</label>
                    <span>" . date('M d, Y', strtotime($profile['created_at'])) . "</span>
                </div>
                <div class=\"detail-item\">
                    <label>Last Login:</label>
                    <span>{$last_login}</span>
                </div>
            </div>

            <div class=\"detail-section\">
                <h4>Activity Statistics</h4>
                <div class=\"detail-item\">
                    <label>Total Orders:</label>
                    <span>{$profile['total_orders']}</span>
                </div>
                <div class=\"detail-item\">
                    <label>Total Products:</label>
                    <span>{$profile['total_products']}</span>
                </div>
                <div class=\"detail-item\">
                    <label>Total Reviews:</label>
                    <span>{$profile['total_reviews']}</span>
                </div>
                <div class=\"detail-item\">
                    <label>Average Rating:</label>
                    <span>{$avg_rating}</span>
                </div>
                <div class=\"detail-item\">
                    <label>Coins Earned:</label>
                    <span>{$profile['total_coins_earned']}</span>
                </div>
            </div>

            <div class=\"detail-section\">
                <h4>Platform Usage</h4>
                <div class=\"detail-item\">
                    <label>Accommodations Listed:</label>
                    <span>{$profile['total_accommodations']}</span>
                </div>
                <div class=\"detail-item\">
                    <label>Print Jobs:</label>
                    <span>{$profile['total_print_jobs']}</span>
                </div>
            </div>
        </div>

        <div class=\"profile-bio\">
            <h4>Bio</h4>
            <p>" . ($profile['bio'] ?: 'No bio available.') . "</p>
        </div>
    </div>
    ";
}
?>
