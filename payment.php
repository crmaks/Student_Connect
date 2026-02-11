<?php
// payment.php - Payment processing system
require_once 'config.php';

class PaymentSystem {
    private $conn;
    
    public function __construct() {
        $this->conn = getDBConnection();
    }
    
    // Process payment for marketplace order
    public function processOrderPayment($order_id, $user_id, $amount, $payment_method) {
        try {
            $this->conn->begin_transaction();
            
            // Check if user has sufficient balance/coins
            $user_balance = $this->getUserBalance($user_id);
            
            if ($payment_method === 'coins') {
                $coins_needed = $amount * 100; // Assuming 100 coins = $1
                if ($user_balance['coins'] < $coins_needed) {
                    throw new Exception('Insufficient coins');
                }
                
                // Deduct coins
                $this->deductCoins($user_id, $coins_needed, "Payment for Order #$order_id");
            } else {
                if ($user_balance['cash_balance'] < $amount) {
                    throw new Exception('Insufficient balance');
                }
                
                // Deduct cash balance
                $this->deductCash($user_id, $amount, "Payment for Order #$order_id");
            }
            
            // Update order payment status
            $stmt = $this->conn->prepare("
                UPDATE orders 
                SET payment_status = 'paid', payment_method = ?, paid_at = NOW() 
                WHERE id = ? AND buyer_id = ?
            ");
            $stmt->bind_param("sii", $payment_method, $order_id, $user_id);
            $stmt->execute();
            
            // Create payment record
            $stmt = $this->conn->prepare("
                INSERT INTO payments 
                (order_id, user_id, amount, payment_method, status, transaction_id) 
                VALUES (?, ?, ?, ?, 'completed', UUID())
            ");
            $stmt->bind_param("iids", $order_id, $user_id, $amount, $payment_method);
            $stmt->execute();
            
            // Transfer to seller's balance (minus commission)
            $commission_rate = 0.05; // 5% platform commission
            $seller_amount = $amount * (1 - $commission_rate);
            
            $this->addSellerBalance($order_id, $seller_amount);
            
            // Award coins for purchase
            $coins_earned = floor($amount); // 1 coin per dollar spent
            $this->awardCoins($user_id, 'product_purchased', $coins_earned);
            
            $this->conn->commit();
            
            // Send notifications
            $this->sendPaymentNotifications($order_id, $user_id);
            
            return [
                'success' => true,
                'message' => 'Payment processed successfully',
                'transaction_id' => $this->conn->insert_id
            ];
            
        } catch (Exception $e) {
            $this->conn->rollback();
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Process printing payment
    public function processPrintPayment($job_id, $user_id, $amount) {
        // Similar implementation for printing payments
    }
    
    // Top up user wallet
    public function topUpWallet($user_id, $amount, $payment_gateway) {
        // Integrate with payment gateways (PayNow, Ecocash, etc.)
        $gateways = [
            'paynow' => $this->processPayNowPayment($amount),
            'ecocash' => $this->processEcoCashPayment($amount),
            'onemoney' => $this->processOneMoneyPayment($amount)
        ];
        
        // After successful gateway processing
        $this->addCashBalance($user_id, $amount, "Top up via $payment_gateway");
        
        // Award bonus coins for top-up
        $bonus_coins = floor($amount * 5); // 5 coins per dollar
        $this->awardCoins($user_id, 'wallet_topup', $bonus_coins);
    }

    private function processPayNowPayment($amount) {
        // PayNow Zimbabwe integration
        // Stub implementation - replace with actual API integration
        return ['status' => 'success', 'transaction_id' => 'paynow_' . uniqid()];
    }

    private function deductCoins($user_id, $amount, $description) {
        // Deduct coins from user's balance
        $stmt = $this->conn->prepare("
            UPDATE users SET coins = coins - ? WHERE id = ?
        ");
        $stmt->bind_param("ii", $amount, $user_id);
        $stmt->execute();

        // Log the transaction (assuming a transactions table exists)
        $stmt = $this->conn->prepare("
            INSERT INTO transactions (user_id, type, amount, description, created_at)
            VALUES (?, 'deduct_coins', ?, ?, NOW())
        ");
        $stmt->bind_param("iis", $user_id, $amount, $description);
        $stmt->execute();
    }

    private function deductCash($user_id, $amount, $description) {
        // Deduct cash balance from user's balance
        $stmt = $this->conn->prepare("
            UPDATE users SET cash_balance = cash_balance - ? WHERE id = ?
        ");
        $stmt->bind_param("di", $amount, $user_id);
        $stmt->execute();

        // Log the transaction
        $stmt = $this->conn->prepare("
            INSERT INTO transactions (user_id, type, amount, description, created_at)
            VALUES (?, 'deduct_cash', ?, ?, NOW())
        ");
        $stmt->bind_param("ids", $user_id, $amount, $description);
        $stmt->execute();
    }

    private function addSellerBalance($order_id, $amount) {
        // Add amount to seller's balance
        $stmt = $this->conn->prepare("
            UPDATE orders o
            JOIN users u ON o.seller_id = u.id
            SET u.cash_balance = u.cash_balance + ?
            WHERE o.id = ?
        ");
        $stmt->bind_param("di", $amount, $order_id);
        $stmt->execute();
    }

    private function awardCoins($user_id, $reason, $amount) {
        // Award coins to user
        $stmt = $this->conn->prepare("
            UPDATE users SET coins = coins + ? WHERE id = ?
        ");
        $stmt->bind_param("ii", $amount, $user_id);
        $stmt->execute();

        // Log the award
        $stmt = $this->conn->prepare("
            INSERT INTO transactions (user_id, type, amount, description, created_at)
            VALUES (?, 'award_coins', ?, ?, NOW())
        ");
        $stmt->bind_param("iis", $user_id, $amount, $reason);
        $stmt->execute();
    }

    private function processEcoCashPayment($amount) {
        // EcoCash integration stub
        return ['status' => 'success', 'transaction_id' => 'ecocash_' . uniqid()];
    }

    private function processOneMoneyPayment($amount) {
        // OneMoney integration stub
        return ['status' => 'success', 'transaction_id' => 'onemoney_' . uniqid()];
    }

    private function addCashBalance($user_id, $amount, $description) {
        // Add cash balance to user
        $stmt = $this->conn->prepare("
            UPDATE users SET cash_balance = cash_balance + ? WHERE id = ?
        ");
        $stmt->bind_param("di", $amount, $user_id);
        $stmt->execute();

        // Log the transaction
        $stmt = $this->conn->prepare("
            INSERT INTO transactions (user_id, type, amount, description, created_at)
            VALUES (?, 'add_cash', ?, ?, NOW())
        ");
        $stmt->bind_param("ids", $user_id, $amount, $description);
        $stmt->execute();
    }

    private function sendNotification($user_id, $type, $message, $link) {
        // Send notification stub - integrate with notification system
        // For now, just log it
        error_log("Notification to user $user_id: $message");
    }

    private function getUserBalance($user_id) {
        $stmt = $this->conn->prepare("
            SELECT coins, cash_balance FROM users WHERE id = ?
        ");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
    
    private function sendPaymentNotifications($order_id, $user_id) {
        // Send to buyer
        $this->sendNotification(
            $user_id,
            'payment_success',
            "Payment for Order #$order_id processed successfully",
            "/orders/$order_id"
        );
        
        // Send to seller
        $stmt = $this->conn->prepare("SELECT seller_id FROM orders WHERE id = ?");
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $seller_id = $stmt->get_result()->fetch_assoc()['seller_id'];
        
        $this->sendNotification(
            $seller_id,
            'order_paid',
            "Order #$order_id has been paid. Amount will be available after delivery.",
            "/vendor/orders/$order_id"
        );
    }
}

// Mobile money integration for Zimbabwe
class MobileMoneyPayment {
    private $api_key;
    private $environment; // 'sandbox' or 'production'
    
    public function __construct($environment = 'sandbox') {
        $this->environment = $environment;
        $this->api_key = $this->getAPIKey();
    }

    private function getAPIKey() {
        // Return API key based on environment
        // In production, this should be loaded from secure config
        return $this->environment === 'production' ? 'prod_api_key' : 'sandbox_api_key';
    }
    
    public function processEcoCashPayment($phone, $amount, $reference) {
        // Integrate with EcoCash API
        $endpoint = $this->environment === 'production' 
            ? 'https://api.ecocash.co.zw/v1/payments'
            : 'https://sandbox.ecocash.co.zw/v1/payments';
        
        $payload = [
            'phone' => $phone,
            'amount' => $amount,
            'reference' => $reference,
            'currency' => 'USD'
        ];
        
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->api_key,
                'Content-Type: application/json'
            ]
        ]);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        return json_decode($response, true);
    }
    
    public function processPayNowPayment($amount, $email, $reference) {
        // PayNow Zimbabwe integration
    }
}
?>