<?php
// delivery.php - Delivery management system
require_once 'config.php';
require_once 'notifications.php';

class DeliverySystem {
    private $conn;
    private $google_maps_api_key = 'YOUR_GOOGLE_MAPS_API_KEY';
    
    public function __construct() {
        $this->conn = getDBConnection();
    }
    
    // Create delivery request
    public function createDelivery($order_id, $pickup_location, $delivery_location, $package_details) {
        $stmt = $this->conn->prepare("
            INSERT INTO deliveries 
            (order_id, pickup_location, delivery_location, package_details, status, estimated_cost) 
            VALUES (?, ?, ?, ?, 'pending', ?)
        ");
        
        $estimated_cost = $this->calculateDeliveryCost($pickup_location, $delivery_location);
        
        $stmt->bind_param(
            "isssd", 
            $order_id, 
            $pickup_location, 
            $delivery_location, 
            $package_details,
            $estimated_cost
        );
        
        $stmt->execute();
        $delivery_id = $this->conn->insert_id;
        
        // Assign to available delivery personnel
        $this->assignDeliveryPerson($delivery_id);
        
        return $delivery_id;
    }
    
    // Calculate delivery cost based on distance
    private function calculateDeliveryCost($origin, $destination) {
        // Use Google Maps Distance Matrix API
        $url = "https://maps.googleapis.com/maps/api/distancematrix/json";
        $params = [
            'origins' => $origin,
            'destinations' => $destination,
            'key' => $this->google_maps_api_key
        ];
        
        $response = file_get_contents($url . '?' . http_build_query($params));
        $data = json_decode($response, true);
        
        if ($data['status'] === 'OK') {
            $distance_meters = $data['rows'][0]['elements'][0]['distance']['value'];
            $distance_km = $distance_meters / 1000;
            
            // Base fare + per km rate
            $base_fare = 2.00; // $2 base fare
            $per_km_rate = 0.50; // $0.50 per km
            
            return $base_fare + ($distance_km * $per_km_rate);
        }
        
        return 5.00; // Default cost
    }
    
    // Assign delivery to available personnel
    private function assignDeliveryPerson($delivery_id) {
        // Find available delivery personnel near pickup location
        $stmt = $this->conn->prepare("
            SELECT dp.id, dp.current_location 
            FROM delivery_personnel dp 
            WHERE dp.status = 'available' 
            AND dp.rating >= 4.0 
            ORDER BY dp.active_deliveries ASC 
            LIMIT 1
        ");
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $person = $result->fetch_assoc();
            
            $stmt = $this->conn->prepare("
                UPDATE deliveries 
                SET assigned_to = ?, status = 'assigned', assigned_at = NOW() 
                WHERE id = ?
            ");
            $stmt->bind_param("ii", $person['id'], $delivery_id);
            $stmt->execute();
            
            // Notify delivery person
            $this->sendDeliveryAssignmentNotification($person['id'], $delivery_id);
        }
    }

    // Send delivery assignment notification
    private function sendDeliveryAssignmentNotification($personnel_id, $delivery_id) {
        $notification = new NotificationSystem();

        // Get delivery details
        $stmt = $this->conn->prepare("
            SELECT d.*, o.id as order_id, p.title as product_name, u.full_name as customer_name
            FROM deliveries d
            JOIN orders o ON d.order_id = o.id
            JOIN marketplace_products p ON o.product_id = p.id
            JOIN users u ON o.buyer_id = u.id
            WHERE d.id = ?
        ");
        $stmt->bind_param("i", $delivery_id);
        $stmt->execute();
        $delivery = $stmt->get_result()->fetch_assoc();

        if ($delivery) {
            // Get personnel user ID
            $stmt = $this->conn->prepare("SELECT user_id FROM delivery_personnel WHERE id = ?");
            $stmt->bind_param("i", $personnel_id);
            $stmt->execute();
            $personnel = $stmt->get_result()->fetch_assoc();

            if ($personnel) {
                $notification->sendNotification(
                    $personnel['user_id'],
                    'delivery_assigned',
                    'New Delivery Assignment',
                    'You have been assigned a new delivery: Order #' . $delivery['order_id'] . ' - ' . $delivery['product_name'] . ' for ' . $delivery['customer_name'],
                    ['delivery_id' => $delivery_id, 'order_id' => $delivery['order_id']]
                );
            }
        }
    }

    // Store tracking history
    private function storeTrackingHistory($delivery_id, $latitude, $longitude) {
        $stmt = $this->conn->prepare("
            INSERT INTO delivery_tracking_history
            (delivery_id, latitude, longitude, timestamp)
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->bind_param("idd", $delivery_id, $latitude, $longitude);
        $stmt->execute();
    }
    
    // Track delivery in real-time
    public function updateDeliveryLocation($delivery_id, $latitude, $longitude) {
        $stmt = $this->conn->prepare("
            UPDATE deliveries 
            SET current_lat = ?, current_lng = ?, last_updated = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("ddi", $latitude, $longitude, $delivery_id);
        $stmt->execute();
        
        // Store tracking history
        $this->storeTrackingHistory($delivery_id, $latitude, $longitude);
    }
    
    // Get delivery tracking data
    public function getDeliveryTracking($delivery_id) {
        $stmt = $this->conn->prepare("
            SELECT 
                d.*,
                dp.full_name as delivery_person_name,
                dp.phone as delivery_person_phone,
                dp.photo as delivery_person_photo,
                o.id as order_id,
                u.full_name as customer_name,
                u.phone as customer_phone
            FROM deliveries d
            LEFT JOIN delivery_personnel dp ON d.assigned_to = dp.id
            LEFT JOIN orders o ON d.order_id = o.id
            LEFT JOIN users u ON o.buyer_id = u.id
            WHERE d.id = ?
        ");
        $stmt->bind_param("i", $delivery_id);
        $stmt->execute();
        
        return $stmt->get_result()->fetch_assoc();
    }
    
    // Student delivery personnel registration
    public function registerDeliveryPersonnel($user_id, $vehicle_type, $license_plate, $id_number) {
        $stmt = $this->conn->prepare("
            INSERT INTO delivery_personnel
            (user_id, vehicle_type, license_plate, id_number, status)
            VALUES (?, ?, ?, ?, 'pending_approval')
        ");
        $stmt->bind_param("isss", $user_id, $vehicle_type, $license_plate, $id_number);
        $stmt->execute();

        // Notify admin for approval
        $this->notifyAdminForApproval($user_id, 'delivery_personnel');
    }

    // Notify admin for approval
    private function notifyAdminForApproval($user_id, $type) {
        $notification = new NotificationSystem();

        // Get admin users
        $stmt = $this->conn->prepare("SELECT id FROM users WHERE is_admin = 1");
        $stmt->execute();
        $admins = $stmt->get_result();

        while ($admin = $admins->fetch_assoc()) {
            $notification->sendNotification(
                $admin['id'],
                'approval_pending',
                'New ' . ucfirst($type) . ' Registration Pending Approval',
                'A new ' . $type . ' registration is pending your approval.',
                ['user_id' => $user_id, 'type' => $type]
            );
        }
    }
    
    // Rate delivery
    public function rateDelivery($delivery_id, $rating, $feedback) {
        $stmt = $this->conn->prepare("
            UPDATE deliveries
            SET customer_rating = ?, customer_feedback = ?
            WHERE id = ?
        ");
        $stmt->bind_param("dsi", $rating, $feedback, $delivery_id);
        $stmt->execute();

        // Update delivery personnel rating
        $this->updatePersonnelRating($delivery_id, $rating);

        // Award coins for rating
        $this->awardCoinsForRating($delivery_id);
    }

    // Update delivery personnel rating based on all customer ratings
    private function updatePersonnelRating($delivery_id, $new_rating) {
        // Get the personnel ID assigned to this delivery
        $stmt = $this->conn->prepare("SELECT assigned_to FROM deliveries WHERE id = ?");
        $stmt->bind_param("i", $delivery_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $delivery = $result->fetch_assoc();

        if (!$delivery || !$delivery['assigned_to']) {
            return; // No personnel assigned
        }

        $personnel_id = $delivery['assigned_to'];

        // Calculate average rating from all completed deliveries with ratings
        $stmt = $this->conn->prepare("
            SELECT AVG(customer_rating) as avg_rating
            FROM deliveries
            WHERE assigned_to = ? AND customer_rating IS NOT NULL
        ");
        $stmt->bind_param("i", $personnel_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        $avg_rating = $row['avg_rating'];

        // If no previous ratings, use the new rating
        if ($avg_rating === null) {
            $avg_rating = $new_rating;
        }

        // Update the personnel's rating
        $stmt = $this->conn->prepare("UPDATE delivery_personnel SET rating = ? WHERE id = ?");
        $stmt->bind_param("di", $avg_rating, $personnel_id);
        $stmt->execute();
    }
    
    // Delivery dashboard for personnel
    public function getPersonnelDeliveries($personnel_id, $status = null) {
        $where_clause = $status ? "AND d.status = ?" : "";
        $query = "
            SELECT 
                d.*,
                o.id as order_id,
                p.title as product_name,
                u.full_name as customer_name,
                u.phone as customer_phone
            FROM deliveries d
            JOIN orders o ON d.order_id = o.id
            JOIN marketplace_products p ON o.product_id = p.id
            JOIN users u ON o.buyer_id = u.id
            WHERE d.assigned_to = ? $where_clause
            ORDER BY d.created_at DESC
        ";
        
        $stmt = $this->conn->prepare($query);
        
        if ($status) {
            $stmt->bind_param("is", $personnel_id, $status);
        } else {
            $stmt->bind_param("i", $personnel_id);
        }
        
        $stmt->execute();
        return $stmt->get_result();
    }

    // Award coins for rating delivery
    private function awardCoinsForRating($delivery_id) {
        // Get the personnel ID assigned to this delivery
        $stmt = $this->conn->prepare("SELECT assigned_to FROM deliveries WHERE id = ?");
        $stmt->bind_param("i", $delivery_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $delivery = $result->fetch_assoc();

        if (!$delivery || !$delivery['assigned_to']) {
            return; // No personnel assigned
        }

        $personnel_id = $delivery['assigned_to'];

        // Get the user ID from delivery_personnel
        $stmt = $this->conn->prepare("SELECT user_id FROM delivery_personnel WHERE id = ?");
        $stmt->bind_param("i", $personnel_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $personnel = $result->fetch_assoc();

        if (!$personnel) {
            return;
        }

        $user_id = $personnel['user_id'];

        // Award 10 coins
        $coins_to_award = 10;
        $stmt = $this->conn->prepare("UPDATE users SET coins = coins + ? WHERE id = ?");
        $stmt->bind_param("ii", $coins_to_award, $user_id);
        $stmt->execute();

        // Log the transaction
        $stmt = $this->conn->prepare("
            INSERT INTO transactions (user_id, type, amount, description, created_at)
            VALUES (?, 'award_coins', ?, 'Coins awarded for delivery rating', NOW())
        ");
        $stmt->bind_param("ii", $user_id, $coins_to_award);
        $stmt->execute();
    }
}

// Function to get coordinates from address using Google Maps Geocoding API
function getCoordinates($address) {
    $api_key = 'YOUR_GOOGLE_MAPS_API_KEY'; // Use the same API key as in the class
    $url = "https://maps.googleapis.com/maps/api/geocode/json";
    $params = [
        'address' => urlencode($address),
        'key' => $api_key
    ];

    $response = file_get_contents($url . '?' . http_build_query($params));
    $data = json_decode($response, true);

    if ($data['status'] === 'OK' && !empty($data['results'])) {
        $location = $data['results'][0]['geometry']['location'];
        return [
            'lat' => $location['lat'],
            'lng' => $location['lng']
        ];
    }

    // Return default coordinates for NUST if geocoding fails
    return [
        'lat' => -17.8249,
        'lng' => 31.0530
    ];
}

// Calculate estimated time of arrival
function calculateETA($delivery) {
    // Placeholder implementation - calculate ETA based on distance and current location
    return "30 minutes";
}

// Generate delivery timeline
function generateTimeline($delivery_id) {
    // Placeholder implementation - generate HTML for delivery timeline
    return "<div class='timeline-item'>Delivery created</div>";
}

// Delivery tracking interface
function getDeliveryMapInterface($delivery_id) {
    $delivery = (new DeliverySystem())->getDeliveryTracking($delivery_id);
    
    if (!$delivery) {
        return '<div class="alert alert-danger">Delivery not found</div>';
    }
    
    $map_html = "
    <div class='delivery-tracking'>
        <div class='tracking-header'>
            <h4>Delivery Tracking</h4>
            <span class='badge badge-" . $delivery['status'] . "'>" . ucfirst($delivery['status']) . "</span>
        </div>

        <div class='delivery-map' id='delivery-map-" . $delivery_id . "' style='height: 300px;'></div>

        <div class='tracking-info'>
            <div class='info-row'>
                <strong>Delivery Person:</strong>
                <span>" . $delivery['delivery_person_name'] . "</span>
            </div>
            <div class='info-row'>
                <strong>Contact:</strong>
                <span>" . $delivery['delivery_person_phone'] . "</span>
            </div>
            <div class='info-row'>
                <strong>Estimated Arrival:</strong>
                <span>" . calculateETA($delivery) . "</span>
            </div>
        </div>

        <div class='tracking-timeline'>
            <h5>Delivery Timeline</h5>
            " . generateTimeline($delivery_id) . "
        </div>
    </div>

    <script>
        initDeliveryMap('delivery-map-" . $delivery_id . "', {
            pickup: " . json_encode(getCoordinates($delivery['pickup_location'])) . ",
            delivery: " . json_encode(getCoordinates($delivery['delivery_location'])) . ",
            current: {
                lat: " . $delivery['current_lat'] . ",
                lng: " . $delivery['current_lng'] . "
            }
        });

        // Real-time updates
        const eventSource = new EventSource('/api/delivery_updates.php?id=" . $delivery_id . "');
        eventSource.onmessage = function(event) {
            const data = JSON.parse(event.data);
            updateDeliveryPosition(data.lat, data.lng);

            if (data.status !== '" . $delivery['status'] . "') {
                location.reload(); // Refresh on status change
            }
        };
    </script>
    ";
    
    return $map_html;
}
