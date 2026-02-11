<?php
// admin.php - Comprehensive admin panel
require_once 'config.php';
require_once 'notifications.php';

class AdminSystem {
    private $conn;
    
    public function __construct() {
        $this->conn = getDBConnection();
    }
    
    // Get system statistics
    public function getSystemStats() {
        $stats = [];
        
        // User statistics
        $stats['total_users'] = $this->getCount('users');
        $stats['active_users'] = $this->getCount('users', "last_login >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $stats['new_users_today'] = $this->getCount('users', "DATE(created_at) = CURDATE()");
        
        // Transaction statistics
        $stats['total_transactions'] = $this->getCount('payments');
        $stats['revenue_today'] = $this->getSum('payments', 'amount', "DATE(created_at) = CURDATE()");
        $stats['total_revenue'] = $this->getSum('payments', 'amount');
        
        // Marketplace statistics
        $stats['total_products'] = $this->getCount('marketplace_products');
        $stats['products_sold'] = $this->getCount('marketplace_products', "status = 'sold'");
        $stats['pending_orders'] = $this->getCount('orders', "status = 'pending'");
        
        // Accommodation statistics
        $stats['total_accommodations'] = $this->getCount('accommodations');
        $stats['available_accommodations'] = $this->getCount('accommodations', "status = 'available'");
        
        // Printing statistics
        $stats['print_jobs_today'] = $this->getCount('print_jobs', "DATE(created_at) = CURDATE()");
        $stats['print_revenue'] = $this->getSum('print_jobs', 'cost', "DATE(created_at) = CURDATE()");
        
        // Coin statistics
        $stats['total_coins'] = $this->getSum('coin_transactions', 'coins');
        $stats['coins_redeemed'] = $this->getSum('redemptions', 'coin_cost');
        
        return $stats;
    }
    
    // User management
    public function getUsers($filters = [], $page = 1, $per_page = 20) {
        $where = [];
        $params = [];
        $types = "";

        if (isset($filters['user_type'])) {
            if ($filters['user_type'] === 'vendor') {
                $where[] = "u.is_vendor = 1";
            } elseif ($filters['user_type'] === 'student') {
                $where[] = "u.is_vendor = 0";
            }
        }

        if (isset($filters['status'])) {
            $where[] = "u.status = ?";
            $params[] = $filters['status'];
            $types .= "s";
        }

        if (isset($filters['search'])) {
            $where[] = "(u.full_name LIKE ? OR u.email LIKE ? OR u.student_id LIKE ?)";
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
            $types .= "sss";
        }

        $where_clause = $where ? "WHERE " . implode(" AND ", $where) : "";
        $offset = ($page - 1) * $per_page;

        $query = "
            SELECT
                u.*,
                COUNT(DISTINCT o.id) as total_orders,
                COUNT(DISTINCT p.id) as total_products,
                SUM(ct.coins) as total_coins_earned
            FROM users u
            LEFT JOIN orders o ON u.id = o.buyer_id
            LEFT JOIN marketplace_products p ON u.id = p.user_id
            LEFT JOIN coin_transactions ct ON u.id = ct.user_id
            $where_clause
            GROUP BY u.id
            ORDER BY u.created_at DESC
            LIMIT ? OFFSET ?
        ";

        $params[] = $per_page;
        $params[] = $offset;
        $types .= "ii";

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();

        return $stmt->get_result();
    }

    // Get detailed user profiles
    public function getUserProfiles($page = 1, $per_page = 10) {
        $offset = ($page - 1) * $per_page;

        $query = "
            SELECT
                u.id,
                u.full_name,
                u.email,
                u.student_id,
                u.phone,
                u.profile_pic,
                u.bio,
                u.faculty,
                u.year_of_study,
                u.is_vendor,
                u.status,
                u.created_at,
                u.last_login,
                COUNT(DISTINCT o.id) as total_orders,
                COUNT(DISTINCT p.id) as total_products,
                SUM(ct.coins) as total_coins_earned,
                COUNT(DISTINCT r.id) as total_reviews,
                AVG(r.rating) as avg_rating
            FROM users u
            LEFT JOIN orders o ON u.id = o.buyer_id
            LEFT JOIN marketplace_products p ON u.id = p.user_id
            LEFT JOIN coin_transactions ct ON u.id = ct.user_id
            LEFT JOIN reviews r ON u.id = r.reviewed_user_id
            GROUP BY u.id
            ORDER BY u.created_at DESC
            LIMIT ? OFFSET ?
        ";

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("ii", $per_page, $offset);
        $stmt->execute();

        return $stmt->get_result();
    }

    // Get detailed user profile by ID
    public function getUserProfile($user_id) {
        $query = "
            SELECT
                u.*,
                COUNT(DISTINCT o.id) as total_orders,
                COUNT(DISTINCT p.id) as total_products,
                SUM(ct.coins) as total_coins_earned,
                COUNT(DISTINCT r.id) as total_reviews,
                AVG(r.rating) as avg_rating,
                COUNT(DISTINCT a.id) as total_accommodations,
                COUNT(DISTINCT pj.id) as total_print_jobs
            FROM users u
            LEFT JOIN orders o ON u.id = o.buyer_id
            LEFT JOIN marketplace_products p ON u.id = p.user_id
            LEFT JOIN coin_transactions ct ON u.id = ct.user_id
            LEFT JOIN reviews r ON u.id = r.reviewed_user_id
            LEFT JOIN accommodations a ON u.id = a.user_id
            LEFT JOIN print_jobs pj ON u.id = pj.user_id
            WHERE u.id = ?
            GROUP BY u.id
        ";

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc();
    }
    
    // Content moderation
    public function getReportedContent($type = null) {
        $where = $type ? "WHERE type = ?" : "";
        $query = "
            SELECT 
                rc.*,
                u.full_name as reporter_name,
                ru.full_name as reported_user_name
            FROM reported_content rc
            LEFT JOIN users u ON rc.reporter_id = u.id
            LEFT JOIN users ru ON rc.reported_user_id = ru.id
            $where
            ORDER BY rc.created_at DESC
        ";
        
        $stmt = $this->conn->prepare($query);
        if ($type) {
            $stmt->bind_param("s", $type);
        }
        $stmt->execute();
        
        return $stmt->get_result();
    }
    
    // Manage vendors
    public function getPendingVendors() {
        $query = "
            SELECT 
                v.*,
                u.full_name,
                u.email,
                u.created_at as user_joined
            FROM vendors v
            JOIN users u ON v.user_id = u.id
            WHERE v.status = 'pending'
            ORDER BY v.created_at ASC
        ";
        
        return $this->conn->query($query);
    }
    
    // Approve/Reject vendor
    public function updateVendorStatus($vendor_id, $status, $notes = '') {
        $stmt = $this->conn->prepare("
            UPDATE vendors 
            SET status = ?, admin_notes = ?, reviewed_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("ssi", $status, $notes, $vendor_id);
        $stmt->execute();
        
        // Get vendor user info
        $stmt = $this->conn->prepare("
            SELECT u.id, u.email, u.full_name 
            FROM vendors v 
            JOIN users u ON v.user_id = u.id 
            WHERE v.id = ?
        ");
        $stmt->bind_param("i", $vendor_id);
        $stmt->execute();
        $vendor = $stmt->get_result()->fetch_assoc();
        
        // Send notification
        $notification = new NotificationSystem();
        
        if ($status === 'approved') {
            $notification->sendNotification(
                $vendor['id'],
                'vendor_approved',
                'Vendor Application Approved',
                'Congratulations! Your vendor application has been approved.',
                ['vendor_id' => $vendor_id]
            );
            
            // Send welcome email
            $this->sendVendorWelcomeEmail($vendor['email'], $vendor['full_name']);
        } else {
            $notification->sendNotification(
                $vendor['id'],
                'vendor_rejected',
                'Vendor Application Update',
                'Your vendor application requires additional information. ' . $notes,
                ['vendor_id' => $vendor_id]
            );
        }
    }
    
    // Manage accommodation listings
    public function verifyAccommodation($accommodation_id, $verified = true, $notes = '') {
        $status = $verified ? 'verified' : 'rejected';
        
        $stmt = $this->conn->prepare("
            UPDATE accommodations 
            SET verification_status = ?, admin_notes = ?, verified_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("ssi", $status, $notes, $accommodation_id);
        $stmt->execute();
        
        // Notify landlord
        $this->notifyLandlord($accommodation_id, $verified, $notes);
    }
    
    // System analytics
    public function getAnalytics($timeframe = '7days') {
        $analytics = [];
        
        // User growth
        $analytics['user_growth'] = $this->getUserGrowth($timeframe);
        
        // Revenue trends
        $analytics['revenue_trends'] = $this->getRevenueTrends($timeframe);
        
        // Popular products
        $analytics['popular_products'] = $this->getPopularProducts($timeframe);
        
        // Busy hours
        $analytics['busy_hours'] = $this->getBusyHours($timeframe);
        
        // Platform usage
        $analytics['platform_usage'] = $this->getPlatformUsage($timeframe);
        
        return $analytics;
    }
    
    // Generate reports
    public function generateReport($report_type, $start_date, $end_date) {
        switch ($report_type) {
            case 'financial':
                return $this->generateFinancialReport($start_date, $end_date);
            case 'user_activity':
                return $this->generateUserActivityReport($start_date, $end_date);
            case 'marketplace':
                return $this->generateMarketplaceReport($start_date, $end_date);
            case 'printing':
                return $this->generatePrintingReport($start_date, $end_date);
            default:
                return null;
        }
    }

    // Generate financial report
    private function generateFinancialReport($start_date, $end_date) {
        // Summary statistics
        $summary_query = "
            SELECT
                COUNT(*) as total_payments,
                SUM(amount) as total_revenue,
                AVG(amount) as avg_payment,
                MIN(amount) as min_payment,
                MAX(amount) as max_payment
            FROM payments
            WHERE created_at BETWEEN ? AND ?
        ";

        $stmt = $this->conn->prepare($summary_query);
        $stmt->bind_param("ss", $start_date, $end_date);
        $stmt->execute();
        $summary = $stmt->get_result()->fetch_assoc();

        // Daily revenue breakdown
        $daily_query = "
            SELECT
                DATE(created_at) as date,
                COUNT(*) as payments_count,
                SUM(amount) as daily_revenue
            FROM payments
            WHERE created_at BETWEEN ? AND ?
            GROUP BY DATE(created_at)
            ORDER BY date
        ";

        $stmt2 = $this->conn->prepare($daily_query);
        $stmt2->bind_param("ss", $start_date, $end_date);
        $stmt2->execute();
        $daily_result = $stmt2->get_result();

        $daily_data = [];
        while ($row = $daily_result->fetch_assoc()) {
            $daily_data[] = $row;
        }

        // Revenue by payment method (assuming there's a payment_method column)
        $method_query = "
            SELECT
                COALESCE(payment_method, 'unknown') as payment_method,
                COUNT(*) as count,
                SUM(amount) as revenue
            FROM payments
            WHERE created_at BETWEEN ? AND ?
            GROUP BY payment_method
            ORDER BY revenue DESC
        ";

        $stmt3 = $this->conn->prepare($method_query);
        $stmt3->bind_param("ss", $start_date, $end_date);
        $stmt3->execute();
        $method_result = $stmt3->get_result();

        $method_data = [];
        while ($row = $method_result->fetch_assoc()) {
            $method_data[] = $row;
        }

        return [
            'summary' => $summary,
            'daily_breakdown' => $daily_data,
            'payment_methods' => $method_data,
            'period' => [
                'start_date' => $start_date,
                'end_date' => $end_date
            ]
        ];
    }

    // Generate user activity report
    private function generateUserActivityReport($start_date, $end_date) {
        // Summary statistics
        $summary_query = "
            SELECT
                COUNT(*) as total_registrations,
                COUNT(CASE WHEN last_login BETWEEN ? AND ? THEN 1 END) as active_users,
                COUNT(CASE WHEN created_at BETWEEN ? AND ? THEN 1 END) as new_registrations,
                COUNT(DISTINCT CASE WHEN last_login BETWEEN ? AND ? THEN id END) as unique_logins
            FROM users
        ";

        $stmt = $this->conn->prepare($summary_query);
        $stmt->bind_param("ssssss", $start_date, $end_date, $start_date, $end_date, $start_date, $end_date);
        $stmt->execute();
        $summary = $stmt->get_result()->fetch_assoc();

        // Daily user activity breakdown
        $daily_query = "
            SELECT
                DATE(created_at) as date,
                COUNT(*) as registrations,
                COUNT(CASE WHEN last_login >= DATE(created_at) THEN 1 END) as logins
            FROM users
            WHERE created_at BETWEEN ? AND ?
            GROUP BY DATE(created_at)
            ORDER BY date
        ";

        $stmt2 = $this->conn->prepare($daily_query);
        $stmt2->bind_param("ss", $start_date, $end_date);
        $stmt2->execute();
        $daily_result = $stmt2->get_result();

        $daily_data = [];
        while ($row = $daily_result->fetch_assoc()) {
            $daily_data[] = $row;
        }

        // User activity by type
        $type_query = "
            SELECT
                CASE WHEN is_vendor = 1 THEN 'vendor' ELSE 'student' END as user_type,
                COUNT(*) as count,
                COUNT(CASE WHEN last_login BETWEEN ? AND ? THEN 1 END) as active_count
            FROM users
            GROUP BY is_vendor
            ORDER BY count DESC
        ";

        $stmt3 = $this->conn->prepare($type_query);
        $stmt3->bind_param("ss", $start_date, $end_date);
        $stmt3->execute();
        $type_result = $stmt3->get_result();

        $type_data = [];
        while ($row = $type_result->fetch_assoc()) {
            $type_data[] = $row;
        }

        return [
            'summary' => $summary,
            'daily_breakdown' => $daily_data,
            'user_types' => $type_data,
            'period' => [
                'start_date' => $start_date,
                'end_date' => $end_date
            ]
        ];
    }

    // Generate marketplace report
    private function generateMarketplaceReport($start_date, $end_date) {
        // Summary statistics
        $summary_query = "
            SELECT
                COUNT(DISTINCT p.id) as total_products,
                COUNT(DISTINCT o.id) as total_orders,
                SUM(o.total_amount) as total_revenue,
                AVG(o.total_amount) as avg_order_value,
                COUNT(DISTINCT o.buyer_id) as unique_buyers
            FROM marketplace_products p
            LEFT JOIN orders o ON p.id = o.product_id AND o.created_at BETWEEN ? AND ?
            WHERE p.created_at BETWEEN ? AND ?
        ";

        $stmt = $this->conn->prepare($summary_query);
        $stmt->bind_param("ssss", $start_date, $end_date, $start_date, $end_date);
        $stmt->execute();
        $summary = $stmt->get_result()->fetch_assoc();

        // Daily marketplace activity
        $daily_query = "
            SELECT
                DATE(o.created_at) as date,
                COUNT(o.id) as orders,
                SUM(o.total_amount) as revenue,
                COUNT(DISTINCT o.buyer_id) as buyers
            FROM orders o
            WHERE o.created_at BETWEEN ? AND ?
            GROUP BY DATE(o.created_at)
            ORDER BY date
        ";

        $stmt2 = $this->conn->prepare($daily_query);
        $stmt2->bind_param("ss", $start_date, $end_date);
        $stmt2->execute();
        $daily_result = $stmt2->get_result();

        $daily_data = [];
        while ($row = $daily_result->fetch_assoc()) {
            $daily_data[] = $row;
        }

        // Top products
        $products_query = "
            SELECT
                p.title,
                COUNT(o.id) as sales,
                SUM(o.total_amount) as revenue
            FROM marketplace_products p
            LEFT JOIN orders o ON p.id = o.product_id AND o.created_at BETWEEN ? AND ?
            WHERE p.created_at BETWEEN ? AND ?
            GROUP BY p.id
            ORDER BY sales DESC
            LIMIT 10
        ";

        $stmt3 = $this->conn->prepare($products_query);
        $stmt3->bind_param("ssss", $start_date, $end_date, $start_date, $end_date);
        $stmt3->execute();
        $products_result = $stmt3->get_result();

        $products_data = [];
        while ($row = $products_result->fetch_assoc()) {
            $products_data[] = $row;
        }

        return [
            'summary' => $summary,
            'daily_breakdown' => $daily_data,
            'top_products' => $products_data,
            'period' => [
                'start_date' => $start_date,
                'end_date' => $end_date
            ]
        ];
    }

    // Generate printing report
    private function generatePrintingReport($start_date, $end_date) {
        // Summary statistics
        $summary_query = "
            SELECT
                COUNT(*) as total_jobs,
                SUM(cost) as total_revenue,
                AVG(cost) as avg_job_cost,
                COUNT(DISTINCT user_id) as unique_users,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_jobs
            FROM print_jobs
            WHERE created_at BETWEEN ? AND ?
        ";

        $stmt = $this->conn->prepare($summary_query);
        $stmt->bind_param("ss", $start_date, $end_date);
        $stmt->execute();
        $summary = $stmt->get_result()->fetch_assoc();

        // Daily printing activity
        $daily_query = "
            SELECT
                DATE(created_at) as date,
                COUNT(*) as jobs,
                SUM(cost) as revenue,
                COUNT(DISTINCT user_id) as users
            FROM print_jobs
            WHERE created_at BETWEEN ? AND ?
            GROUP BY DATE(created_at)
            ORDER BY date
        ";

        $stmt2 = $this->conn->prepare($daily_query);
        $stmt2->bind_param("ss", $start_date, $end_date);
        $stmt2->execute();
        $daily_result = $stmt2->get_result();

        $daily_data = [];
        while ($row = $daily_result->fetch_assoc()) {
            $daily_data[] = $row;
        }

        // Printing by status
        $status_query = "
            SELECT
                status,
                COUNT(*) as count,
                SUM(cost) as revenue
            FROM print_jobs
            WHERE created_at BETWEEN ? AND ?
            GROUP BY status
            ORDER BY count DESC
        ";

        $stmt3 = $this->conn->prepare($status_query);
        $stmt3->bind_param("ss", $start_date, $end_date);
        $stmt3->execute();
        $status_result = $stmt3->get_result();

        $status_data = [];
        while ($row = $status_result->fetch_assoc()) {
            $status_data[] = $row;
        }

        return [
            'summary' => $summary,
            'daily_breakdown' => $daily_data,
            'status_breakdown' => $status_data,
            'period' => [
                'start_date' => $start_date,
                'end_date' => $end_date
            ]
        ];
    }
    
    // System settings
    public function updateSystemSettings($settings) {
        foreach ($settings as $key => $value) {
            $stmt = $this->conn->prepare("
                INSERT INTO system_settings (setting_key, setting_value) 
                VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $stmt->bind_param("sss", $key, $value, $value);
            $stmt->execute();
        }
        
        // Clear cache
        $this->clearCache();
    }
    
    // Backup system
    public function createBackup($type = 'full') {
        $backup_file = 'backups/backup_' . date('Y-m-d_H-i-s') . '.sql';
        
        // Get all tables
        $tables = [];
        $result = $this->conn->query('SHOW TABLES');
        while ($row = $result->fetch_row()) {
            $tables[] = $row[0];
        }
        
        $output = '';
        foreach ($tables as $table) {
            // Skip backup tables for partial backups
            if ($type === 'partial' && strpos($table, 'backup_') === 0) {
                continue;
            }
            
            // Table structure
            $result = $this->conn->query("SHOW CREATE TABLE `$table`");
            $row = $result->fetch_row();
            $output .= "\n\n" . $row[1] . ";\n\n";
            
            // Table data
            $result = $this->conn->query("SELECT * FROM `$table`");
            while ($row = $result->fetch_row()) {
                $output .= "INSERT INTO `$table` VALUES(";
                $values = array_map(function($value) {
                    return $value === null ? 'NULL' : "'" . $this->conn->real_escape_string($value) . "'";
                }, $row);
                $output .= implode(',', $values) . ");\n";
            }
        }
        
        // Save to file
        file_put_contents($backup_file, $output);
        
        // Store backup record
        $stmt = $this->conn->prepare("
            INSERT INTO system_backups (backup_file, backup_type, size) 
            VALUES (?, ?, ?)
        ");
        $size = filesize($backup_file);
        $stmt->bind_param("ssi", $backup_file, $type, $size);
        $stmt->execute();
        
        return $backup_file;
    }
    
    // Security monitoring
    public function getSecurityLogs($limit = 100) {
        $query = "
            SELECT * FROM security_logs 
            ORDER BY created_at DESC 
            LIMIT ?
        ";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $limit);
        $stmt->execute();
        
        return $stmt->get_result();
    }
    
    // Flag suspicious activity
    public function flagSuspiciousActivity($user_id, $activity_type, $details) {
        $stmt = $this->conn->prepare("
            INSERT INTO security_logs (user_id, activity_type, details, severity) 
            VALUES (?, ?, ?, 'high')
        ");
        $stmt->bind_param("iss", $user_id, $activity_type, $details);
        $stmt->execute();
        
        // Send alert to admins
        $this->sendSecurityAlert($user_id, $activity_type, $details);
        
        // Temporarily restrict account if multiple flags
        $flag_count = $this->getFlagCount($user_id);
        if ($flag_count >= 3) {
            $this->restrictAccount($user_id);
        }
    }
    
    // Analytics helper methods
    private function getUserGrowth($timeframe = '7days') {
        $days = $timeframe === '7days' ? 7 : 30;
        $query = "
            SELECT DATE(created_at) as date, COUNT(*) as count
            FROM users
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL $days DAY)
            GROUP BY DATE(created_at)
            ORDER BY date
        ";
        $result = $this->conn->query($query);
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        return $data;
    }

    private function getRevenueTrends($timeframe = '7days') {
        $days = $timeframe === '7days' ? 7 : 30;
        $query = "
            SELECT DATE(created_at) as date, SUM(amount) as amount
            FROM payments
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL $days DAY)
            GROUP BY DATE(created_at)
            ORDER BY date
        ";
        $result = $this->conn->query($query);
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        return $data;
    }

    private function getPopularProducts($timeframe = '7days') {
        $days = $timeframe === '7days' ? 7 : 30;
        $query = "
            SELECT p.title, COUNT(o.id) as sales
            FROM marketplace_products p
            LEFT JOIN orders o ON p.id = o.product_id AND o.created_at >= DATE_SUB(NOW(), INTERVAL $days DAY)
            GROUP BY p.id
            ORDER BY sales DESC
            LIMIT 10
        ";
        $result = $this->conn->query($query);
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        return $data;
    }

    private function getBusyHours($timeframe = '7days') {
        $days = $timeframe === '7days' ? 7 : 30;
        $query = "
            SELECT HOUR(created_at) as hour, COUNT(*) as count
            FROM print_jobs
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL $days DAY)
            GROUP BY HOUR(created_at)
            ORDER BY count DESC
        ";
        $result = $this->conn->query($query);
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        return $data;
    }

    private function getPlatformUsage($timeframe = '7days') {
        $days = $timeframe === '7days' ? 7 : 30;
        $usage = [];

        // Chat messages
        $result = $this->conn->query("SELECT COUNT(*) as count FROM chat_messages WHERE created_at >= DATE_SUB(NOW(), INTERVAL $days DAY)");
        $usage['chat_messages'] = $result->fetch_assoc()['count'];

        // Print jobs
        $result = $this->conn->query("SELECT COUNT(*) as count FROM print_jobs WHERE created_at >= DATE_SUB(NOW(), INTERVAL $days DAY)");
        $usage['print_jobs'] = $result->fetch_assoc()['count'];

        // Marketplace transactions
        $result = $this->conn->query("SELECT COUNT(*) as count FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL $days DAY)");
        $usage['marketplace_transactions'] = $result->fetch_assoc()['count'];

        return $usage;
    }

    private function getCount($table, $conditions = '') {
        $where = $conditions ? "WHERE $conditions" : "";
        $result = $this->conn->query("SELECT COUNT(*) as count FROM $table $where");
        return $result->fetch_assoc()['count'];
    }

    private function getSum($table, $column, $conditions = '') {
        $where = $conditions ? "WHERE $conditions" : "";
        $result = $this->conn->query("SELECT SUM($column) as total FROM $table $where");
        return $result->fetch_assoc()['total'] ?? 0;
    }

    // Notification methods
    private function sendVendorWelcomeEmail($email, $name) {
        // Simple email sending - in production, use PHPMailer or similar
        $subject = "Welcome to NUST Student Connect - Vendor Portal";
        $message = "Dear $name,\n\nYour vendor application has been approved. You can now access the vendor portal.\n\nBest regards,\nNUST Student Connect Team";
        mail($email, $subject, $message);
    }

    private function notifyLandlord($accommodation_id, $verified, $notes) {
        // Get landlord info
        $stmt = $this->conn->prepare("
            SELECT u.email, u.full_name, a.title
            FROM accommodations a
            JOIN users u ON a.user_id = u.id
            WHERE a.id = ?
        ");
        $stmt->bind_param("i", $accommodation_id);
        $stmt->execute();
        $landlord = $stmt->get_result()->fetch_assoc();

        $status = $verified ? 'approved' : 'rejected';
        $subject = "Accommodation Listing $status";
        $message = "Dear {$landlord['full_name']},\n\nYour accommodation listing '{$landlord['title']}' has been $status.\n\n$notes\n\nBest regards,\nNUST Housing Office";

        mail($landlord['email'], $subject, $message);
    }

    private function clearCache() {
        // Simple cache clearing - in production, implement proper caching
        // For now, just return true
        return true;
    }

    private function sendSecurityAlert($user_id, $activity_type, $details) {
        // Send alert to admin email
        $admin_email = 'admin@nustconnect.edu'; // Configure this
        $subject = "Security Alert: Suspicious Activity";
        $message = "Suspicious activity detected:\n\nUser ID: $user_id\nActivity: $activity_type\nDetails: $details\n\nPlease investigate.";
        mail($admin_email, $subject, $message);
    }

    private function restrictAccount($user_id) {
        $stmt = $this->conn->prepare("UPDATE users SET status = 'restricted' WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
    }

    private function getFlagCount($user_id) {
        $result = $this->conn->query("SELECT COUNT(*) as count FROM security_logs WHERE user_id = $user_id AND severity = 'high'");
        return $result->fetch_assoc()['count'];
    }
}

// Admin dashboard interface
function renderAdminDashboard() {
    $admin = new AdminSystem();
    $stats = $admin->getSystemStats();
    $analytics = $admin->getAnalytics('7days');
    
    return "
    <div class='admin-dashboard'>
        <div class='dashboard-header'>
            <h2>Admin Dashboard</h2>
            <div class='last-updated'>Last updated: " . date('H:i:s') . "</div>
        </div>
        
        <div class='stats-grid'>
            <div class='stat-card stat-primary'>
                <div class='stat-icon'><i class='fas fa-users'></i></div>
                <div class='stat-content'>
                    <h3>" . number_format($stats['total_users']) . "</h3>
                    <p>Total Users</p>
                    <small>" . number_format($stats['new_users_today']) . " new today</small>
                </div>
            </div>
            
            <div class='stat-card stat-success'>
                <div class='stat-icon'><i class='fas fa-dollar-sign'></i></div>
                <div class='stat-content'>
                    <h3>$" . number_format($stats['revenue_today'], 2) . "</h3>
                    <p>Today's Revenue</p>
                    <small>$" . number_format($stats['total_revenue'], 2) . " total</small>
                </div>
            </div>
            
            <div class='stat-card stat-warning'>
                <div class='stat-icon'><i class='fas fa-shopping-cart'></i></div>
                <div class='stat-content'>
                    <h3>" . number_format($stats['pending_orders']) . "</h3>
                    <p>Pending Orders</p>
                    <small>" . number_format($stats['products_sold']) . " sold</small>
                </div>
            </div>
            
            <div class='stat-card stat-info'>
                <div class='stat-icon'><i class='fas fa-print'></i></div>
                <div class='stat-content'>
                    <h3>" . number_format($stats['print_jobs_today']) . "</h3>
                    <p>Print Jobs Today</p>
                    <small>$" . number_format($stats['print_revenue'], 2) . " revenue</small>
                </div>
            </div>
        </div>
        
        <div class='dashboard-charts'>
            <div class='chart-container'>
                <h4>User Growth</h4>
                <div class='chart' id='user-growth-chart'></div>
            </div>
            
            <div class='chart-container'>
                <h4>Revenue Trends</h4>
                <div class='chart' id='revenue-chart'></div>
            </div>
        </div>
        
        <div class='recent-activities'>
            <h4>Recent Activities</h4>
            <div class='activity-list'>
                " . renderRecentActivities() . "
            </div>
        </div>
        
        <div class='quick-actions'>
            <h4>Quick Actions</h4>
            <div class='action-buttons'>
                <button class='btn-action' onclick='manageUsers()'>
                    <i class='fas fa-user-cog'></i> Manage Users
                </button>
                <button class='btn-action' onclick='reviewVendors()'>
                    <i class='fas fa-store'></i> Review Vendors
                </button>
                <button class='btn-action' onclick='moderateContent()'>
                    <i class='fas fa-flag'></i> Moderate Content
                </button>
                <button class='btn-action' onclick='viewReports()'>
                    <i class='fas fa-chart-bar'></i> View Reports
                </button>
                <button class='btn-action' onclick='systemSettings()'>
                    <i class='fas fa-cog'></i> System Settings
                </button>
                <button class='btn-action' onclick='createBackup()'>
                    <i class='fas fa-database'></i> Create Backup
                </button>
            </div>
        </div>

        <div class='user-profiles-section'>
            <h4>User Profiles</h4>
            <div class='user-profiles-list'>
                " . renderUserProfiles() . "
            </div>
        </div>
    </div>

    <!-- User Profile Modal -->
    <div id='user-profile-modal' class='modal'>
        <div class='modal-content'>
            <span class='close' onclick='closeUserProfileModal()'>&times;</span>
            <div id='user-profile-details'></div>
        </div>
    </div>
    
    <script>
        // Initialize charts
        new Chart(document.getElementById('user-growth-chart'), {
            type: 'line',
            data: {
                labels: " . json_encode(array_column($analytics['user_growth'], 'date')) . ",
                datasets: [{
                    label: 'New Users',
                    data: " . json_encode(array_column($analytics['user_growth'], 'count')) . ",
                    borderColor: '#007bff',
                    backgroundColor: 'rgba(0, 123, 255, 0.1)'
                }]
            }
        });

        new Chart(document.getElementById('revenue-chart'), {
            type: 'bar',
            data: {
                labels: " . json_encode(array_column($analytics['revenue_trends'], 'date')) . ",
                datasets: [{
                    label: 'Revenue ($)',
                    data: " . json_encode(array_column($analytics['revenue_trends'], 'amount')) . ",
                    backgroundColor: '#28a745'
                }]
            }
        });

        // User profile modal functions
        function viewUserProfile(userId) {
            fetch('api.php?action=get_user_profile&user_id=' + userId)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('user-profile-details').innerHTML = data.html;
                        document.getElementById('user-profile-modal').style.display = 'block';
                    } else {
                        alert('Error loading user profile');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error loading user profile');
                });
        }

        function closeUserProfileModal() {
            document.getElementById('user-profile-modal').style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('user-profile-modal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }
    </script>
    ";
}

// Render recent activities (placeholder)
function renderRecentActivities() {
    return "<div class='activity-item'>System initialized successfully</div>";
}

// Render user profiles list
function renderUserProfiles() {
    $admin = new AdminSystem();
    $profiles = $admin->getUserProfiles();

    $html = "<div class='user-profiles-grid'>";

    while ($profile = $profiles->fetch_assoc()) {
        $profile_pic = $profile['profile_pic'] ?: 'default-avatar.png';
        $user_type = $profile['is_vendor'] ? 'Vendor' : 'Student';
        $status_class = $profile['status'] === 'active' ? 'status-active' : 'status-inactive';
        $avg_rating = $profile['avg_rating'] ? number_format($profile['avg_rating'], 1) : 'N/A';

        $html .= "
        <div class='user-profile-card'>
            <div class='profile-header'>
                <img src='uploads/{$profile_pic}' alt='Profile Picture' class='profile-avatar'>
                <div class='profile-info'>
                    <h5>{$profile['full_name']}</h5>
                    <p class='user-type'>{$user_type}</p>
                    <span class='status-badge {$status_class}'>{$profile['status']}</span>
                </div>
            </div>
            <div class='profile-stats'>
                <div class='stat-item'>
                    <i class='fas fa-shopping-cart'></i>
                    <span>{$profile['total_orders']} Orders</span>
                </div>
                <div class='stat-item'>
                    <i class='fas fa-star'></i>
                    <span>{$avg_rating} Rating</span>
                </div>
                <div class='stat-item'>
                    <i class='fas fa-coins'></i>
                    <span>{$profile['total_coins_earned']} Coins</span>
                </div>
            </div>
            <button class='btn-view-details' onclick='viewUserProfile({$profile['id']})'>
                <i class='fas fa-eye'></i> View Details
            </button>
        </div>
        ";
    }

    $html .= "</div>";
    return $html;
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
    <div class='user-profile-details'>
        <div class='profile-header-large'>
            <img src='uploads/{$profile_pic}' alt='Profile Picture' class='profile-avatar-large'>
            <div class='profile-info-large'>
                <h3>{$profile['full_name']}</h3>
                <p class='user-type-large'>{$user_type}</p>
                <p class='email'>{$profile['email']}</p>
                <p class='student-id'>Student ID: {$profile['student_id']}</p>
            </div>
        </div>

        <div class='profile-details-grid'>
            <div class='detail-section'>
                <h4>Basic Information</h4>
                <div class='detail-item'>
                    <label>Phone:</label>
                    <span>{$profile['phone']}</span>
                </div>
                <div class='detail-item'>
                    <label>Faculty:</label>
                    <span>{$profile['faculty']}</span>
                </div>
                <div class='detail-item'>
                    <label>Year of Study:</label>
                    <span>{$profile['year_of_study']}</span>
                </div>
                <div class='detail-item'>
                    <label>Joined:</label>
                    <span>" . date('M d, Y', strtotime($profile['created_at'])) . "</span>
                </div>
                <div class='detail-item'>
                    <label>Last Login:</label>
                    <span>{$last_login}</span>
                </div>
            </div>

            <div class='detail-section'>
                <h4>Activity Statistics</h4>
                <div class='detail-item'>
                    <label>Total Orders:</label>
                    <span>{$profile['total_orders']}</span>
                </div>
                <div class='detail-item'>
                    <label>Total Products:</label>
                    <span>{$profile['total_products']}</span>
                </div>
                <div class='detail-item'>
                    <label>Total Reviews:</label>
                    <span>{$profile['total_reviews']}</span>
                </div>
                <div class='detail-item'>
                    <label>Average Rating:</label>
                    <span>{$avg_rating}</span>
                </div>
                <div class='detail-item'>
                    <label>Coins Earned:</label>
                    <span>{$profile['total_coins_earned']}</span>
                </div>
            </div>

            <div class='detail-section'>
                <h4>Platform Usage</h4>
                <div class='detail-item'>
                    <label>Accommodations Listed:</label>
                    <span>{$profile['total_accommodations']}</span>
                </div>
                <div class='detail-item'>
                    <label>Print Jobs:</label>
                    <span>{$profile['total_print_jobs']}</span>
                </div>
            </div>
        </div>

        <div class='profile-bio'>
            <h4>Bio</h4>
            <p>" . ($profile['bio'] ?: 'No bio available.') . "</p>
        </div>
    </div>
    ";
}
?>
