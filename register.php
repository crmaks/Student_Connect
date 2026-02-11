<?php
// register.php - User registration
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = $_POST['full_name'];
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $student_id = $_POST['student_id'] ?? null;
    $user_type = $_POST['user_type'] ?? 'student';
    
    $conn = getDBConnection();
    
    // Check if email already exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows > 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Email already registered'
        ]);
        exit;
    }
    
    // Insert user
    $stmt = $conn->prepare("
        INSERT INTO users (full_name, email, password, student_id) 
        VALUES (?, ?, ?, ?)
    ");
    $stmt->bind_param("ssss", $full_name, $email, $password, $student_id);
    
    if ($stmt->execute()) {
        $user_id = $conn->insert_id;
        
        // If vendor, create vendor record
        if ($user_type === 'vendor') {
            $business_name = $_POST['business_name'];
            $business_type = $_POST['business_type'];
            $license_number = $_POST['license_number'];
            
            $stmt = $conn->prepare("
                INSERT INTO vendors (user_id, business_name, business_type, license_number) 
                VALUES (?, ?, ?, ?)
            ");
            $stmt->bind_param("isss", $user_id, $business_name, $business_type, $license_number);
            $stmt->execute();
            
            // Update user type
            $stmt = $conn->prepare("UPDATE users SET is_vendor = TRUE WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
        }
        
        // Set session
        $_SESSION['user_id'] = $user_id;
        $_SESSION['user_type'] = $user_type;
        $_SESSION['user_name'] = $full_name;
        
        // Award welcome coins
        awardCoins($user_id, 'welcome', 100);
        
        echo json_encode([
            'success' => true,
            'message' => 'Registration successful',
            'redirect' => 'dashboard.php'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Registration failed: ' . $conn->error
        ]);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - NUST Student Connect</title>
    <style>
        .register-container {
            max-width: 500px;
            margin: 50px auto;
            padding: 30px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .user-type-selector {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .user-type-btn {
            flex: 1;
            padding: 12px;
            border: 2px solid #dee2e6;
            background: white;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            transition: all 0.3s;
        }
        
        .user-type-btn.active {
            border-color: #007bff;
            background: #e9f2ff;
            color: #007bff;
        }
        
        .vendor-fields {
            display: none;
        }
        
        .vendor-fields.show {
            display: block;
            animation: fadeIn 0.5s;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
    <div class="register-container">
        <h2>Create Your Account</h2>
        
        <div class="user-type-selector">
            <button class="user-type-btn active" data-type="student">Student</button>
            <button class="user-type-btn" data-type="vendor">Vendor</button>
            <button class="user-type-btn" data-type="landlord">Landlord</button>
        </div>
        
        <form id="register-form">
            <input type="hidden" name="user_type" value="student" id="user_type">
            
            <div class="form-group">
                <label>Full Name *</label>
                <input type="text" name="full_name" required>
            </div>
            
            <div class="form-group">
                <label>Email *</label>
                <input type="email" name="email" required>
            </div>
            
            <div class="form-group">
                <label>Password *</label>
                <input type="password" name="password" required minlength="6">
            </div>
            
            <div class="form-group">
                <label>Student ID (for students)</label>
                <input type="text" name="student_id" id="student_id">
            </div>
            
            <div class="vendor-fields" id="vendor_fields">
                <div class="form-group">
                    <label>Business Name *</label>
                    <input type="text" name="business_name">
                </div>
                
                <div class="form-group">
                    <label>Business Type</label>
                    <select name="business_type">
                        <option value="food">Food & Beverage</option>
                        <option value="retail">Retail</option>
                        <option value="services">Services</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Business License Number</label>
                    <input type="text" name="license_number">
                </div>
            </div>
            
            <div class="vendor-fields" id="landlord_fields">
                <div class="form-group">
                    <label>Phone Number *</label>
                    <input type="tel" name="phone">
                </div>
            </div>
            
            <button type="submit" class="btn-submit">Register</button>
            
            <p style="margin-top: 20px;">
                Already have an account? <a href="login.php">Login here</a>
            </p>
        </form>
    </div>
    
    <script>
        // User type selection
        document.querySelectorAll('.user-type-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.user-type-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                
                const type = this.dataset.type;
                document.getElementById('user_type').value = type;
                
                // Show/hide relevant fields
                document.getElementById('vendor_fields').classList.remove('show');
                document.getElementById('landlord_fields').classList.remove('show');
                
                if (type === 'vendor') {
                    document.getElementById('vendor_fields').classList.add('show');
                    document.getElementById('student_id').required = false;
                } else if (type === 'landlord') {
                    document.getElementById('landlord_fields').classList.add('show');
                    document.getElementById('student_id').required = false;
                } else {
                    document.getElementById('student_id').required = true;
                }
            });
        });
        
        // Form submission
        document.getElementById('register-form').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            fetch('register.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Registration successful! You earned 100 welcome coins!');
                    window.location.href = data.redirect;
                } else {
                    alert('Error: ' + data.message);
                }
            });
        });
    </script>
</body>
</html>