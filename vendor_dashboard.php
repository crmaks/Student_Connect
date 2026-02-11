<?php
// vendor_dashboard.php - Vendor-specific functionality
require_once 'config.php';

if (!isLoggedIn() || $_SESSION['user_type'] !== 'vendor') {
    header('Location: login.php');
    exit();
}

$user = getCurrentUser();

// Get vendor stats
function getVendorStats($user_id) {
    $conn = getDBConnection();
    
    $stats = [];
    
    // Total sales
    $stmt = $conn->prepare("
        SELECT SUM(total_price) as total_sales 
        FROM orders 
        WHERE seller_id = ? AND status = 'delivered'
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stats['total_sales'] = $stmt->get_result()->fetch_assoc()['total_sales'] ?? 0;
    
    // Pending orders
    $stmt = $conn->prepare("
        SELECT COUNT(*) as pending_orders 
        FROM orders 
        WHERE seller_id = ? AND status IN ('pending', 'confirmed')
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stats['pending_orders'] = $stmt->get_result()->fetch_assoc()['pending_orders'] ?? 0;
    
    // Product views
    $stmt = $conn->prepare("
        SELECT SUM(views) as product_views 
        FROM marketplace_products 
        WHERE user_id = ? AND status = 'active'
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stats['product_views'] = $stmt->get_result()->fetch_assoc()['product_views'] ?? 0;
    
    // Average rating
    $stmt = $conn->prepare("
        SELECT AVG(r.rating) as rating 
        FROM reviews r 
        JOIN orders o ON r.order_id = o.id 
        WHERE o.seller_id = ?
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stats['rating'] = round($stmt->get_result()->fetch_assoc()['rating'] ?? 0, 2);
    
    return $stats;
}

// Get vendor products
function getVendorProducts($user_id) {
    $conn = getDBConnection();
    
    $stmt = $conn->prepare("
        SELECT * FROM marketplace_products 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 50
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    
    return $stmt->get_result();
}

// Get vendor orders
function getVendorOrders($user_id) {
    $conn = getDBConnection();
    
    $stmt = $conn->prepare("
        SELECT o.*, p.title, u.full_name as buyer_name 
        FROM orders o 
        JOIN marketplace_products p ON o.product_id = p.id 
        JOIN users u ON o.buyer_id = u.id 
        WHERE o.seller_id = ? 
        ORDER BY o.created_at DESC 
        LIMIT 50
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    
    return $stmt->get_result();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vendor Dashboard - NUST Student Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Vendor-specific styles */
        .vendor-header {
            background: linear-gradient(to right, #28a745, #20c997);
            color: white;
            padding: 20px 0;
        }
        
        .vendor-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 30px 0;
        }
        
        .vendor-stat-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            text-align: center;
        }
        
        .vendor-stat-card i {
            font-size: 2.5rem;
            margin-bottom: 15px;
            color: #28a745;
        }
        
        .vendor-stat-card h3 {
            font-size: 2rem;
            margin-bottom: 5px;
        }
        
        .vendor-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
            border-bottom: 2px solid #dee2e6;
        }
        
        .vendor-tab {
            padding: 12px 25px;
            background: none;
            border: none;
            border-bottom: 3px solid transparent;
            cursor: pointer;
            font-weight: bold;
            color: #6c757d;
        }
        
        .vendor-tab.active {
            color: #28a745;
            border-bottom-color: #28a745;
        }
        
        .vendor-content {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            padding: 30px;
        }
        
        .product-form, .order-table {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            font-size: 1rem;
        }
        
        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }
        
        .btn-submit {
            background: #28a745;
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 5px;
            font-size: 1rem;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .btn-submit:hover {
            background: #218838;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }
        
        th {
            background: #f8f9fa;
            font-weight: bold;
        }
        
        .status-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
        }
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d1ecf1; color: #0c5460; }
        .status-shipped { background: #d4edda; color: #155724; }
        .status-delivered { background: #28a745; color: white; }
    </style>
</head>
<body>
    <div class="vendor-header">
        <div class="container">
            <h1><i class="fas fa-store"></i> Vendor Dashboard</h1>
            <p>Welcome, <?php echo htmlspecialchars($user['full_name']); ?> | Business: <?php echo htmlspecialchars($user['business_name'] ?? 'Not set'); ?></p>
        </div>
    </div>
    
    <div class="container">
        <div class="vendor-stats">
            <?php $stats = getVendorStats($user['id']); ?>
            <div class="vendor-stat-card">
                <i class="fas fa-dollar-sign"></i>
                <h3>$<?php echo number_format($stats['total_sales'], 2); ?></h3>
                <p>Total Sales</p>
            </div>
            
            <div class="vendor-stat-card">
                <i class="fas fa-shopping-cart"></i>
                <h3><?php echo $stats['pending_orders']; ?></h3>
                <p>Pending Orders</p>
            </div>
            
            <div class="vendor-stat-card">
                <i class="fas fa-eye"></i>
                <h3><?php echo $stats['product_views']; ?></h3>
                <p>Product Views</p>
            </div>
            
            <div class="vendor-stat-card">
                <i class="fas fa-star"></i>
                <h3><?php echo $stats['rating']; ?>/5</h3>
                <p>Average Rating</p>
            </div>
        </div>
        
        <div class="vendor-tabs">
            <button class="vendor-tab active" data-tab="products">My Products</button>
            <button class="vendor-tab" data-tab="orders">Orders</button>
            <button class="vendor-tab" data-tab="add-product">Add New Product</button>
            <button class="vendor-tab" data-tab="analytics">Analytics</button>
        </div>
        
        <div class="vendor-content">
            <!-- Products Tab -->
            <div id="products-tab" class="tab-content active">
                <h2>My Products</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Price</th>
                            <th>Views</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $products = getVendorProducts($user['id']);
                        while ($product = $products->fetch_assoc()): 
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($product['title']); ?></strong><br>
                                <small><?php echo substr($product['description'], 0, 50); ?>...</small>
                            </td>
                            <td>$<?php echo number_format($product['price'], 2); ?></td>
                            <td><?php echo $product['views']; ?></td>
                            <td>
                                <span class="status-badge status-<?php echo $product['status']; ?>">
                                    <?php echo ucfirst($product['status']); ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn-action btn-edit" data-id="<?php echo $product['id']; ?>">Edit</button>
                                <button class="btn-action btn-delete" data-id="<?php echo $product['id']; ?>">Delete</button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Orders Tab -->
            <div id="orders-tab" class="tab-content">
                <h2>Recent Orders</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Product</th>
                            <th>Buyer</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $orders = getVendorOrders($user['id']);
                        while ($order = $orders->fetch_assoc()): 
                        ?>
                        <tr>
                            <td>#<?php echo str_pad($order['id'], 6, '0', STR_PAD_LEFT); ?></td>
                            <td><?php echo htmlspecialchars($order['title']); ?></td>
                            <td><?php echo htmlspecialchars($order['buyer_name']); ?></td>
                            <td>$<?php echo number_format($order['total_price'], 2); ?></td>
                            <td>
                                <span class="status-badge status-<?php echo $order['status']; ?>">
                                    <?php echo ucfirst($order['status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($order['created_at'])); ?></td>
                            <td>
                                <?php if ($order['status'] === 'pending'): ?>
                                <button class="btn-action btn-confirm" data-id="<?php echo $order['id']; ?>">Confirm</button>
                                <?php elseif ($order['status'] === 'confirmed'): ?>
                                <button class="btn-action btn-ship" data-id="<?php echo $order['id']; ?>">Mark as Shipped</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Add Product Tab -->
            <div id="add-product-tab" class="tab-content">
                <h2>Add New Product</h2>
                <form class="product-form" id="add-product-form" enctype="multipart/form-data">
                    <div class="form-group">
                        <label for="title">Product Title *</label>
                        <input type="text" id="title" name="title" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Description *</label>
                        <textarea id="description" name="description" required></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="price">Price ($) *</label>
                        <input type="number" id="price" name="price" step="0.01" min="0.01" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="category">Category</label>
                        <select id="category" name="category">
                            <option value="textbooks">Textbooks</option>
                            <option value="electronics">Electronics</option>
                            <option value="furniture">Furniture</option>
                            <option value="clothing">Clothing</option>
                            <option value="services">Services</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="delivery_option">Delivery Option</label>
                        <select id="delivery_option" name="delivery_option">
                            <option value="pickup">Pickup Only</option>
                            <option value="delivery">Delivery Only</option>
                            <option value="both">Both</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="product_image">Product Image</label>
                        <input type="file" id="product_image" name="product_image" accept="image/*">
                    </div>
                    
                    <button type="submit" class="btn-submit">List Product</button>
                </form>
            </div>
            
            <!-- Analytics Tab -->
            <div id="analytics-tab" class="tab-content">
                <h2>Sales Analytics</h2>
                <div id="sales-chart" style="height: 300px;"></div>
                
                <div class="analytics-stats" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 30px;">
                    <div class="analytics-card">
                        <h3>Top Products</h3>
                        <ul id="top-products"></ul>
                    </div>
                    
                    <div class="analytics-card">
                        <h3>Best Selling Categories</h3>
                        <ul id="top-categories"></ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Tab switching
        document.querySelectorAll('.vendor-tab').forEach(tab => {
            tab.addEventListener('click', function() {
                document.querySelectorAll('.vendor-tab').forEach(t => t.classList.remove('active'));
                document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
                
                this.classList.add('active');
                document.getElementById(this.dataset.tab + '-tab').classList.add('active');
            });
        });
        
        // Add product form submission
        document.getElementById('add-product-form').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            fetch('api.php?action=list_product', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Product listed successfully!');
                    this.reset();
                    // Refresh products list
                    location.reload();
                } else {
                    alert('Error: ' + data.error);
                }
            });
        });
        
        // Order actions
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('btn-confirm')) {
                const orderId = e.target.dataset.id;
                updateOrderStatus(orderId, 'confirmed');
            }
            
            if (e.target.classList.contains('btn-ship')) {
                const orderId = e.target.dataset.id;
                updateOrderStatus(orderId, 'shipped');
            }
        });
        
        function updateOrderStatus(orderId, status) {
            fetch('vendor_api.php?action=update_order', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `order_id=${orderId}&status=${status}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Order status updated!');
                    location.reload();
                }
            });
        }
        
        // Load analytics
        if (document.getElementById('analytics-tab')) {
            fetch('vendor_api.php?action=get_analytics')
                .then(response => response.json())
                .then(data => {
                    // Initialize chart (using Chart.js would be ideal here)
                    document.getElementById('top-products').innerHTML = data.top_products.map(p => 
                        `<li>${p.title} - ${p.sales} sold</li>`
                    ).join('');
                    
                    document.getElementById('top-categories').innerHTML = data.top_categories.map(c => 
                        `<li>${c.category} - $${c.revenue}</li>`
                    ).join('');
                });
        }
    </script>
</body>
</html>