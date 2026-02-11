// app.js - Enhanced JavaScript functionality
document.addEventListener('DOMContentLoaded', function() {
    // Initialize real-time chat updates
    if (document.getElementById('chatroom-panel')) {
        startChatPolling();
    }
    
    // Initialize accommodation map with real data
    if (document.getElementById('map')) {
        loadAccommodationsOnMap();
    }
    
    // Initialize file uploads with progress
    initFileUploads();
    
    // Initialize AI assistant with real responses
    initAIAssistant();
    
    // Initialize coin earning activities
    initCoinSystem();
    
    // Initialize vendor dashboard if vendor
    if (document.querySelector('.vendor-dashboard')) {
        initVendorDashboard();
    }
});

// Real-time chat functionality
function startChatPolling() {
    let lastMessageId = 0;
    
    setInterval(() => {
        const activeRoom = document.querySelector('.chat-room.active');
        if (activeRoom) {
            const roomId = activeRoom.dataset.roomId;
            
            fetch(`api.php?action=get_messages&room_id=${roomId}&last_id=${lastMessageId}`)
                .then(response => response.json())
                .then(messages => {
                    if (messages.length > 0) {
                        const messagesContainer = document.querySelector('.chat-messages');
                        messages.forEach(msg => {
                            const messageDiv = createMessageElement(msg);
                            messagesContainer.appendChild(messageDiv);
                            lastMessageId = Math.max(lastMessageId, msg.id);
                        });
                        
                        // Auto-scroll to bottom
                        messagesContainer.scrollTop = messagesContainer.scrollHeight;
                    }
                });
        }
    }, 3000); // Poll every 3 seconds
}

function createMessageElement(message) {
    const isCurrentUser = message.user_id === currentUserId;
    const div = document.createElement('div');
    div.className = `message ${isCurrentUser ? 'sent' : ''}`;
    
    const time = new Date(message.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    
    div.innerHTML = `
        <div class="message-content">
            <div class="message-header">
                <strong>${message.full_name}</strong>
                <small>${time}</small>
            </div>
            <p>${escapeHtml(message.message)}</p>
        </div>
    `;
    
    return div;
}

// Accommodation map with real data
function loadAccommodationsOnMap() {
    fetch('api.php?action=get_accommodations')
        .then(response => response.json())
        .then(accommodations => {
            accommodations.forEach(acc => {
                L.marker([acc.latitude, acc.longitude])
                    .addTo(map)
                    .bindPopup(`
                        <b>${escapeHtml(acc.title)}</b><br>
                        $${acc.price}/month<br>
                        ${acc.type} - ${acc.bedrooms} bed, ${acc.bathrooms} bath<br>
                        <button onclick="viewAccommodation(${acc.id})">View Details</button>
                    `);
            });
        });
}

function viewAccommodation(id) {
    // Show accommodation details modal
    fetch(`get_accommodation.php?id=${id}`)
        .then(response => response.json())
        .then(data => {
            showAccommodationModal(data);
        });
}

// File upload with progress
function initFileUploads() {
    const uploadAreas = document.querySelectorAll('.upload-area');
    
    uploadAreas.forEach(area => {
        const input = area.querySelector('input[type="file"]');
        const progress = area.querySelector('.upload-progress');
        
        area.addEventListener('click', () => input.click());
        area.addEventListener('dragover', (e) => {
            e.preventDefault();
            area.classList.add('dragover');
        });
        
        area.addEventListener('dragleave', () => {
            area.classList.remove('dragover');
        });
        
        area.addEventListener('drop', (e) => {
            e.preventDefault();
            area.classList.remove('dragover');
            
            if (e.dataTransfer.files.length) {
                input.files = e.dataTransfer.files;
                handleFileUpload(input.files[0], progress);
            }
        });
        
        input.addEventListener('change', () => {
            if (input.files.length) {
                handleFileUpload(input.files[0], progress);
            }
        });
    });
}

function handleFileUpload(file, progressBar) {
    const formData = new FormData();
    formData.append('file', file);
    
    // Show progress bar
    progressBar.style.display = 'block';
    
    const xhr = new XMLHttpRequest();
    
    xhr.upload.addEventListener('progress', (e) => {
        if (e.lengthComputable) {
            const percent = (e.loaded / e.total) * 100;
            progressBar.style.width = `${percent}%`;
        }
    });
    
    xhr.addEventListener('load', () => {
        const response = JSON.parse(xhr.responseText);
        if (response.success) {
            progressBar.style.backgroundColor = '#28a745';
            showNotification('File uploaded successfully!', 'success');
        } else {
            progressBar.style.backgroundColor = '#dc3545';
            showNotification('Upload failed: ' + response.error, 'error');
        }
    });
    
    xhr.open('POST', 'upload.php');
    xhr.send(formData);
}

// AI Assistant with real API calls
function initAIAssistant() {
    const aiButton = document.querySelector('.ask-ai-btn');
    const aiInput = document.querySelector('.ai-input');
    
    if (aiButton) {
        aiButton.addEventListener('click', () => {
            const query = aiInput ? aiInput.value.trim() : '';
            
            if (query) {
                fetch('api.php?action=ai_query', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `query=${encodeURIComponent(query)}`
                })
                .then(response => response.json())
                .then(data => {
                    showAIResponse(data.response);
                    aiInput.value = '';
                });
            } else {
                // Show default AI interface
                showAIChatInterface();
            }
        });
    }
}

function showAIChatInterface() {
    const modal = document.createElement('div');
    modal.className = 'ai-chat-modal';
    
    modal.innerHTML = `
        <div class="ai-chat-container">
            <div class="ai-header">
                <h3><i class="fas fa-robot"></i> NUST AI Assistant</h3>
                <button class="close-ai">&times;</button>
            </div>
            <div class="ai-messages">
                <div class="ai-message bot">
                    <p>Hello! I'm your NUST Student Connect assistant. How can I help you today?</p>
                </div>
            </div>
            <div class="ai-input-area">
                <input type="text" placeholder="Ask about printing, accommodation, coins, etc..." class="ai-chat-input">
                <button class="ai-send-btn"><i class="fas fa-paper-plane"></i></button>
            </div>
            <div class="ai-quick-questions">
                <button class="quick-question" data-question="Where can I print documents?">Printing locations</button>
                <button class="quick-question" data-question="How do I earn coins?">Earn coins</button>
                <button class="quick-question" data-question="Find accommodation near campus">Find housing</button>
            </div>
        </div>
    `;
    
    document.body.appendChild(modal);
    
    // Add event listeners
    modal.querySelector('.close-ai').addEventListener('click', () => {
        modal.remove();
    });
    
    modal.querySelector('.ai-send-btn').addEventListener('click', sendAIMessage);
    modal.querySelector('.ai-chat-input').addEventListener('keypress', (e) => {
        if (e.key === 'Enter') sendAIMessage();
    });
    
    modal.querySelectorAll('.quick-question').forEach(btn => {
        btn.addEventListener('click', (e) => {
            const question = e.target.dataset.question;
            modal.querySelector('.ai-chat-input').value = question;
            sendAIMessage();
        });
    });
    
    function sendAIMessage() {
        const input = modal.querySelector('.ai-chat-input');
        const message = input.value.trim();
        
        if (message) {
            // Add user message
            const userMsg = document.createElement('div');
            userMsg.className = 'ai-message user';
            userMsg.innerHTML = `<p>${escapeHtml(message)}</p>`;
            modal.querySelector('.ai-messages').appendChild(userMsg);
            
            input.value = '';
            
            // Get AI response
            fetch('api.php?action=ai_query', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `query=${encodeURIComponent(message)}`
            })
            .then(response => response.json())
            .then(data => {
                const botMsg = document.createElement('div');
                botMsg.className = 'ai-message bot';
                botMsg.innerHTML = `<p>${data.response}</p>`;
                modal.querySelector('.ai-messages').appendChild(botMsg);
                
                // Scroll to bottom
                modal.querySelector('.ai-messages').scrollTop = modal.querySelector('.ai-messages').scrollHeight;
            });
        }
    }
}

// Coin system functionality
function initCoinSystem() {
    // Award coins for daily login
    if (!localStorage.getItem('last_login') || localStorage.getItem('last_login') !== new Date().toDateString()) {
        awardCoins('daily_login');
        localStorage.setItem('last_login', new Date().toDateString());
    }
    
    // Track marketplace purchases for coin rewards
    document.querySelectorAll('.btn-buy').forEach(btn => {
        btn.addEventListener('click', function() {
            const price = parseFloat(this.closest('.product-card').querySelector('.product-price').textContent.replace('$', ''));
            awardCoins('product_purchased', Math.floor(price * 5)); // 5 coins per dollar
        });
    });
    
    // Track chat participation
    const chatInput = document.querySelector('.chat-input input');
    if (chatInput) {
        let messageCount = 0;
        
        document.querySelector('.chat-input button').addEventListener('click', () => {
            messageCount++;
            if (messageCount % 5 === 0) {
                awardCoins('chat_participation');
            }
        });
    }
}

function awardCoins(activity, customAmount = null) {
    fetch('api.php?action=award_coins', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `activity=${activity}${customAmount ? `&amount=${customAmount}` : ''}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.coins_awarded > 0) {
            showNotification(`🎉 You earned ${data.coins_awarded} Grab Coins!`, 'success');
            
            // Update coin display
            const coinDisplay = document.querySelector('.coins-display span');
            if (coinDisplay) {
                coinDisplay.textContent = `${data.total_coins} Coins`;
            }
        }
    });
}

// Vendor dashboard functionality
function initVendorDashboard() {
    // Load vendor statistics
    loadVendorStats();
    
    // Initialize product management
    initProductManagement();
    
    // Initialize order management
    initOrderManagement();
}

function loadVendorStats() {
    fetch('vendor_api.php?action=get_stats')
        .then(response => response.json())
        .then(stats => {
            document.querySelector('.total-sales').textContent = `$${stats.total_sales}`;
            document.querySelector('.pending-orders').textContent = stats.pending_orders;
            document.querySelector('.product-views').textContent = stats.product_views;
            document.querySelector('.vendor-rating').textContent = `${stats.rating}/5`;
        });
}

// Utility functions
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `notification ${type}`;
    notification.innerHTML = `
        <p>${message}</p>
        <button class="close-notification">&times;</button>
    `;
    
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.classList.add('show');
    }, 10);
    
    notification.querySelector('.close-notification').addEventListener('click', () => {
        notification.classList.remove('show');
        setTimeout(() => notification.remove(), 300);
    });
    
    setTimeout(() => {
        notification.classList.remove('show');
        setTimeout(() => notification.remove(), 300);
    }, 5000);
}

// Add CSS for new components
const additionalStyles = `
    .notification {
        position: fixed;
        top: 20px;
        right: 20px;
        background: white;
        padding: 15px 20px;
        border-radius: 8px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        transform: translateX(150%);
        transition: transform 0.3s ease;
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: space-between;
        min-width: 300px;
    }
    
    .notification.show {
        transform: translateX(0);
    }
    
    .notification.success {
        border-left: 4px solid #28a745;
    }
    
    .notification.error {
        border-left: 4px solid #dc3545;
    }
    
    .notification.info {
        border-left: 4px solid #17a2b8;
    }
    
    .close-notification {
        background: none;
        border: none;
        font-size: 1.5rem;
        cursor: pointer;
        margin-left: 15px;
    }
    
    .ai-chat-modal {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.5);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 10000;
    }
    
    .ai-chat-container {
        background: white;
        width: 90%;
        max-width: 500px;
        height: 600px;
        border-radius: 10px;
        display: flex;
        flex-direction: column;
    }
    
    .ai-header {
        padding: 20px;
        border-bottom: 1px solid #dee2e6;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    
    .ai-messages {
        flex-grow: 1;
        padding: 20px;
        overflow-y: auto;
    }
    
    .ai-message {
        margin-bottom: 15px;
        max-width: 80%;
    }
    
    .ai-message.bot {
        margin-right: auto;
        background: #f8f9fa;
        padding: 10px 15px;
        border-radius: 10px;
    }
    
    .ai-message.user {
        margin-left: auto;
        background: #007bff;
        color: white;
        padding: 10px 15px;
        border-radius: 10px;
    }
    
    .ai-input-area {
        padding: 20px;
        border-top: 1px solid #dee2e6;
        display: flex;
        gap: 10px;
    }
    
    .ai-chat-input {
        flex-grow: 1;
        padding: 10px 15px;
        border: 1px solid #dee2e6;
        border-radius: 20px;
    }
    
    .ai-send-btn {
        background: #007bff;
        color: white;
        border: none;
        border-radius: 50%;
        width: 40px;
        height: 40px;
        cursor: pointer;
    }
    
    .ai-quick-questions {
        padding: 0 20px 20px;
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }
    
    .quick-question {
        padding: 5px 10px;
        background: #e9ecef;
        border: none;
        border-radius: 15px;
        font-size: 0.9rem;
        cursor: pointer;
    }
    
    .upload-progress {
        height: 4px;
        background: #007bff;
        width: 0%;
        transition: width 0.3s ease;
        margin-top: 10px;
        border-radius: 2px;
    }
    
    .dragover {
        border-color: #007bff !important;
        background: rgba(0,123,255,0.1) !important;
    }
    
    .vendor-dashboard {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }
    
    .vendor-stat-card {
        background: white;
        padding: 20px;
        border-radius: 10px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    }
    
    .product-management table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
    }
    
    .product-management th,
    .product-management td {
        padding: 12px;
        text-align: left;
        border-bottom: 1px solid #dee2e6;
    }
    
    .product-management th {
        background: #f8f9fa;
        font-weight: bold;
    }
    
    .btn-action {
        padding: 5px 10px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-size: 0.9rem;
    }
    
    .btn-edit {
        background: #ffc107;
        color: black;
    }
    
    .btn-delete {
        background: #dc3545;
        color: white;
    }
`;

const styleSheet = document.createElement('style');
styleSheet.textContent = additionalStyles;
document.head.appendChild(styleSheet);