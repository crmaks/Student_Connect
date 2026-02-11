<?php
// notifications.php - Real-time notification system
require_once 'config.php';

// Include required libraries
require_once 'vendor/pusher-http-php-master/src/Pusher.php';
require_once 'vendor/PHPMailer-master/src/PHPMailer.php';
require_once 'vendor/PHPMailer-master/src/SMTP.php';
require_once 'vendor/PHPMailer-master/src/Exception.php';
require_once 'vendor/twilio-php-master/src/Twilio/autoload.php';

// Use statements for classes
use Pusher\Pusher;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;
use Twilio\Rest\Client;

class NotificationSystem {
    private $conn;
    private $pusher; // For real-time notifications
    
    public function __construct() {
        $this->conn = getDBConnection();
        
        // Initialize Pusher for real-time
        $this->pusher = new Pusher\Pusher(
            'YOUR_PUSHER_APP_KEY',
            'YOUR_PUSHER_APP_SECRET',
            'YOUR_PUSHER_APP_ID',
            ['cluster' => 'mt1', 'useTLS' => true]
        );
    }
    
    // Send notification to user
    public function sendNotification($user_id, $type, $title, $message, $data = []) {
        $stmt = $this->conn->prepare("
            INSERT INTO notifications 
            (user_id, type, title, message, data, is_read) 
            VALUES (?, ?, ?, ?, ?, 0)
        ");
        
        $data_json = json_encode($data);
        $stmt->bind_param("issss", $user_id, $type, $title, $message, $data_json);
        $stmt->execute();
        
        $notification_id = $this->conn->insert_id;
        
        // Send real-time notification via WebSocket
        $this->sendRealtimeNotification($user_id, [
            'id' => $notification_id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
            'timestamp' => time()
        ]);
        
        // Send email if user has email notifications enabled
        $this->sendEmailNotification($user_id, $title, $message);
        
        // Send SMS for important notifications
        if (in_array($type, ['order_delivered', 'payment_failed', 'security_alert'])) {
            $this->sendSMSNotification($user_id, $message);
        }
        
        return $notification_id;
    }
    
    // Send real-time notification via WebSocket
    private function sendRealtimeNotification($user_id, $notification) {
        $this->pusher->trigger("user-$user_id", 'new-notification', $notification);
    }
    
    // Get user notifications
    public function getUserNotifications($user_id, $limit = 20, $offset = 0) {
        $stmt = $this->conn->prepare("
            SELECT * FROM notifications 
            WHERE user_id = ? 
            ORDER BY created_at DESC 
            LIMIT ? OFFSET ?
        ");
        $stmt->bind_param("iii", $user_id, $limit, $offset);
        $stmt->execute();
        
        return $stmt->get_result();
    }
    
    // Mark notification as read
    public function markAsRead($notification_id, $user_id) {
        $stmt = $this->conn->prepare("
            UPDATE notifications 
            SET is_read = 1, read_at = NOW() 
            WHERE id = ? AND user_id = ?
        ");
        $stmt->bind_param("ii", $notification_id, $user_id);
        return $stmt->execute();
    }
    
    // Get unread count
    public function getUnreadCount($user_id) {
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) as count FROM notifications 
            WHERE user_id = ? AND is_read = 0
        ");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        
        $result = $stmt->get_result()->fetch_assoc();
        return $result['count'];
    }
    
    // Send email notification
    private function sendEmailNotification($user_id, $subject, $message) {
        $stmt = $this->conn->prepare("
            SELECT email, notification_preferences FROM users WHERE id = ?
        ");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        
        $user = $stmt->get_result()->fetch_assoc();
        
        if ($user && strpos($user['notification_preferences'], 'email') !== false) {
            // Send email using PHPMailer or similar
            $mail = new PHPMailer\PHPMailer\PHPMailer();
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'notifications@nustconnect.edu';
            $mail->Password = 'YOUR_EMAIL_PASSWORD';
            $mail->SMTPSecure = 'tls';
            $mail->Port = 587;
            
            $mail->setFrom('notifications@nustconnect.edu', 'NUST Student Connect');
            $mail->addAddress($user['email']);
            $mail->Subject = $subject;
            $mail->Body = $this->formatEmailTemplate($subject, $message);
            $mail->isHTML(true);
            
            // $mail->send(); // Uncomment in production
        }
    }
    
    // Send SMS notification
    private function sendSMSNotification($user_id, $message) {
        $stmt = $this->conn->prepare("SELECT phone FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        
        $user = $stmt->get_result()->fetch_assoc();
        
        if ($user && $user['phone']) {
            // Integrate with SMS gateway (Twilio, Africa's Talking, etc.)
            $account_sid = 'YOUR_TWILIO_SID';
            $auth_token = 'YOUR_TWILIO_TOKEN';
            $twilio_number = "+1234567890";
            
            $client = new Twilio\Rest\Client($account_sid, $auth_token);
            
            $client->messages->create(
                $user['phone'],
                [
                    'from' => $twilio_number,
                    'body' => "NUST Connect: " . substr($message, 0, 140)
                ]
            );
        }
    }
    
    // Send push notification to mobile app
    public function sendPushNotification($user_id, $title, $body, $data = []) {
        // Get user's FCM tokens
        $stmt = $this->conn->prepare("
            SELECT fcm_token FROM user_devices WHERE user_id = ?
        ");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        
        $tokens = [];
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $tokens[] = $row['fcm_token'];
        }
        
        if (!empty($tokens)) {
            // Send via Firebase Cloud Messaging
            $url = 'https://fcm.googleapis.com/fcm/send';
            
            $fields = [
                'registration_ids' => $tokens,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                    'sound' => 'default'
                ],
                'data' => $data
            ];
            
            $headers = [
                'Authorization: key=YOUR_FCM_SERVER_KEY',
                'Content-Type: application/json'
            ];
            
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POSTFIELDS => json_encode($fields)
            ]);
            
            curl_exec($ch);
            curl_close($ch);
        }
    }
}

// Notification types and templates
class NotificationTemplates {
    public static function getTemplate($type, $data = []) {
        $templates = [
            'order_placed' => [
                'title' => 'Order Confirmed',
                'message' => 'Your order #{$order_id} has been placed successfully.',
                'icon' => 'shopping-cart'
            ],
            'order_shipped' => [
                'title' => 'Order Shipped',
                'message' => 'Your order #{$order_id} has been shipped. Track it in your orders.',
                'icon' => 'truck'
            ],
            'payment_received' => [
                'title' => 'Payment Received',
                'message' => 'Payment of ${$amount} has been received for order #{$order_id}.',
                'icon' => 'dollar-sign'
            ],
            'coins_earned' => [
                'title' => 'Coins Earned!',
                'message' => 'You earned {$coins} Grab Coins for {$activity}.',
                'icon' => 'coins'
            ],
            'chat_mention' => [
                'title' => 'You were mentioned',
                'message' => '{$username} mentioned you in {$chatroom}.',
                'icon' => 'at'
            ],
            'accommodation_match' => [
                'title' => 'New Accommodation Match',
                'message' => 'A new property matching your preferences is available near campus.',
                'icon' => 'home'
            ],
            'print_ready' => [
                'title' => 'Print Job Ready',
                'message' => 'Your print job #{$job_id} is ready for pickup at {$location}.',
                'icon' => 'print'
            ],
            'security_alert' => [
                'title' => 'Security Alert',
                'message' => 'Unusual activity detected on your account. Please verify.',
                'icon' => 'shield-alt'
            ]
        ];
        
        $template = $templates[$type] ?? [
            'title' => 'Notification',
            'message' => 'You have a new notification.',
            'icon' => 'bell'
        ];
        
        // Replace placeholders with actual data
        foreach ($data as $key => $value) {
            $template['message'] = str_replace('{$' . $key . '}', $value, $template['message']);
        }
        
        return $template;
    }
}

// Real-time notification endpoint
if (isset($_GET['action']) && $_GET['action'] === 'subscribe') {
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');
    
    $user_id = $_SESSION['user_id'] ?? 0;
    
    if ($user_id) {
        $last_id = $_GET['last_id'] ?? 0;
        
        while (true) {
            // Check for new notifications
            $conn = getDBConnection();
            $stmt = $conn->prepare("
                SELECT * FROM notifications 
                WHERE user_id = ? AND id > ? 
                ORDER BY id ASC LIMIT 1
            ");
            $stmt->bind_param("ii", $user_id, $last_id);
            $stmt->execute();
            
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $notification = $result->fetch_assoc();
                $last_id = $notification['id'];
                
                echo "data: " . json_encode($notification) . "\n\n";
                ob_flush();
                flush();
            }
            
            sleep(2); // Check every 2 seconds
        }
    }
}
?>