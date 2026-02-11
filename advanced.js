// advanced.js - Advanced features and optimizations

// Progressive Web App (PWA) functionality
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/service-worker.js')
            .then(registration => {
                console.log('ServiceWorker registration successful');
            })
            .catch(err => {
                console.log('ServiceWorker registration failed: ', err);
            });
    });
}

// Service Worker for offline functionality
const serviceWorkerCode = `
// service-worker.js
const CACHE_NAME = 'nust-connect-v1';
const urlsToCache = [
    '/',
    '/styles/main.css',
    '/scripts/app.js',
    '/images/logo.png',
    '/offline.html'
];

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => cache.addAll(urlsToCache))
    );
});

self.addEventListener('fetch', event => {
    event.respondWith(
        caches.match(event.request)
            .then(response => {
                if (response) {
                    return response;
                }
                return fetch(event.request)
                    .then(response => {
                        if (!response || response.status !== 200) {
                            return response;
                        }
                        const responseToCache = response.clone();
                        caches.open(CACHE_NAME)
                            .then(cache => {
                                cache.put(event.request, responseToCache);
                            });
                        return response;
                    })
                    .catch(() => {
                        return caches.match('/offline.html');
                    });
            })
    );
});
`;

// Real-time collaboration for study groups
class StudyGroupCollaboration {
    constructor(groupId) {
        this.groupId = groupId;
        this.socket = io.connect('https://socket.nustconnect.edu');
        this.documents = new Map();
        this.init();
    }
    
    init() {
        // Join study group room
        this.socket.emit('join-study-group', this.groupId);
        
        // Document collaboration
        this.socket.on('document-update', (data) => {
            this.updateDocument(data.docId, data.content, data.userId);
        });
        
        // Whiteboard collaboration
        this.socket.on('whiteboard-update', (data) => {
            this.updateWhiteboard(data.drawings);
        });
        
        // Video chat
        this.socket.on('video-offer', (data) => {
            this.handleVideoOffer(data.offer, data.userId);
        });
        
        this.socket.on('video-answer', (data) => {
            this.handleVideoAnswer(data.answer, data.userId);
        });
    }
    
    // Document editing with operational transform
    async editDocument(docId, operation) {
        const transformedOp = await this.transformOperation(docId, operation);
        this.documents.get(docId).apply(transformedOp);
        
        // Broadcast to group
        this.socket.emit('document-edit', {
            groupId: this.groupId,
            docId: docId,
            operation: transformedOp
        });
        
        return transformedOp;
    }
    
    // Screen sharing
    async startScreenShare() {
        try {
            const stream = await navigator.mediaDevices.getDisplayMedia({
                video: { cursor: 'always' },
                audio: false
            });
            
            this.screenStream = stream;
            
            // Create new peer connection for screen share
            const peerConnection = new RTCPeerConnection(this.iceConfig);
            peerConnection.addStream(stream);
            
            // Send offer to group
            const offer = await peerConnection.createOffer();
            await peerConnection.setLocalDescription(offer);
            
            this.socket.emit('screen-share-offer', {
                groupId: this.groupId,
                offer: offer
            });
            
        } catch (err) {
            console.error('Screen sharing failed:', err);
        }
    }
    
    // Shared whiteboard
    initWhiteboard(canvasId) {
        const canvas = document.getElementById(canvasId);
        const ctx = canvas.getContext('2d');
        let drawing = false;
        let lastX = 0;
        let lastY = 0;
        
        canvas.addEventListener('mousedown', (e) => {
            drawing = true;
            [lastX, lastY] = [e.offsetX, e.offsetY];
        });
        
        canvas.addEventListener('mousemove', (e) => {
            if (!drawing) return;
            
            ctx.beginPath();
            ctx.moveTo(lastX, lastY);
            ctx.lineTo(e.offsetX, e.offsetY);
            ctx.stroke();
            
            // Send drawing data
            this.socket.emit('whiteboard-draw', {
                groupId: this.groupId,
                fromX: lastX,
                fromY: lastY,
                toX: e.offsetX,
                toY: e.offsetY,
                color: ctx.strokeStyle,
                width: ctx.lineWidth
            });
            
            [lastX, lastY] = [e.offsetX, e.offsetY];
        });
        
        canvas.addEventListener('mouseup', () => drawing = false);
        canvas.addEventListener('mouseout', () => drawing = false);
    }
}

// AI-powered study assistant
class AIStudyAssistant {
    constructor() {
        this.apiEndpoint = 'https://api.nustconnect.ai/v1/study';
        this.conversationHistory = [];
    }
    
    async askQuestion(question, subject, context = '') {
        const response = await fetch(this.apiEndpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${this.getApiKey()}`
            },
            body: JSON.stringify({
                question: question,
                subject: subject,
                context: context,
                history: this.conversationHistory.slice(-5), // Last 5 messages
                student_level: this.getStudentLevel(),
                learning_style: this.getLearningStyle()
            })
        });
        
        const data = await response.json();
        
        // Store in conversation history
        this.conversationHistory.push({
            role: 'user',
            content: question
        });
        this.conversationHistory.push({
            role: 'assistant',
            content: data.answer
        });
        
        return {
            answer: data.answer,
            explanations: data.explanations,
            related_resources: data.related_resources,
            practice_questions: data.practice_questions
        };
    }
    
    async generateStudyPlan(subjects, examDate, hoursPerDay) {
        const response = await fetch(`${this.apiEndpoint}/plan`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                subjects: subjects,
                exam_date: examDate,
                hours_per_day: hoursPerDay,
                current_level: this.getPerformanceData()
            })
        });
        
        return await response.json();
    }
    
    async explainConcept(concept, depth = 'basic') {
        const response = await fetch(`${this.apiEndpoint}/explain`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                concept: concept,
                depth: depth,
                examples_needed: true,
                visual_aids: true
            })
        });
        
        return await response.json();
    }
    
    // Smart flashcard generator
    async generateFlashcards(topic, count = 20) {
        const response = await fetch(`${this.apiEndpoint}/flashcards`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                topic: topic,
                count: count,
                include_images: true,
                difficulty_level: 'mixed'
            })
        });
        
        const flashcards = await response.json();
        
        // Implement spaced repetition algorithm
        this.scheduleFlashcards(flashcards);
        
        return flashcards;
    }
    
    // Spaced repetition scheduling
    scheduleFlashcards(flashcards) {
        const schedule = [];
        const intervals = [1, 2, 4, 7, 15, 30]; // Days between reviews
        
        flashcards.forEach((card, index) => {
            intervals.forEach(interval => {
                schedule.push({
                    card_id: card.id,
                    review_date: new Date(Date.now() + interval * 24 * 60 * 60 * 1000),
                    difficulty: 'medium'
                });
            });
        });
        
        localStorage.setItem(`flashcards_${topic}_schedule`, JSON.stringify(schedule));
    }
}

// Advanced search with AI
class IntelligentSearch {
    constructor() {
        this.searchIndex = null;
        this.filters = {
            category: null,
            price_range: null,
            location: null,
            rating: null,
            availability: null
        };
    }
    
    async search(query, options = {}) {
        // Semantic search using embeddings
        const embedding = await this.getQueryEmbedding(query);
        
        // Hybrid search: vector + keyword
        const results = await this.hybridSearch(embedding, query, options);
        
        // Apply personalization
        const personalizedResults = this.applyPersonalization(results);
        
        // Apply filters
        const filteredResults = this.applyFilters(personalizedResults);
        
        // Rank results
        const rankedResults = this.rankResults(filteredResults, query);
        
        return rankedResults;
    }
    
    async getQueryEmbedding(query) {
        // Use OpenAI or similar for embeddings
        const response = await fetch('https://api.openai.com/v1/embeddings', {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${OPENAI_API_KEY}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                model: 'text-embedding-ada-002',
                input: query
            })
        });
        
        const data = await response.json();
        return data.data[0].embedding;
    }
    
    hybridSearch(embedding, query, options) {
        // Combine vector search and traditional search
        return Promise.all([
            this.vectorSearch(embedding, options),
            this.keywordSearch(query, options)
        ]).then(([vectorResults, keywordResults]) => {
            return this.mergeResults(vectorResults, keywordResults);
        });
    }
    
    applyPersonalization(results) {
        const userPreferences = this.getUserPreferences();
        const userHistory = this.getUserHistory();
        
        return results.map(result => {
            let score = result.score || 0;
            
            // Boost based on user preferences
            if (userPreferences.categories.includes(result.category)) {
                score *= 1.2;
            }
            
            // Boost based on user history
            if (userHistory.viewed_items.includes(result.id)) {
                score *= 1.1;
            }
            
            // Boost items from preferred sellers
            if (userPreferences.preferred_sellers.includes(result.seller_id)) {
                score *= 1.15;
            }
            
            return { ...result, personalized_score: score };
        });
    }
    
    rankResults(results, query) {
        return results.sort((a, b) => {
            // Combine relevance score, personalized score, and recency
            const scoreA = this.calculateFinalScore(a, query);
            const scoreB = this.calculateFinalScore(b, query);
            return scoreB - scoreA;
        });
    }
    
    calculateFinalScore(item, query) {
        const weights = {
            relevance: 0.4,
            personalization: 0.3,
            recency: 0.15,
            popularity: 0.1,
            quality: 0.05
        };
        
        return (
            (item.relevance_score || 0) * weights.relevance +
            (item.personalized_score || 0) * weights.personalization +
            (this.getRecencyScore(item.created_at) * weights.recency) +
            (item.popularity_score || 0) * weights.popularity +
            (item.quality_score || 0) * weights.quality
        );
    }
}

// Performance monitoring and analytics
class PerformanceMonitor {
    constructor() {
        this.metrics = {
            page_load_times: [],
            api_response_times: {},
            user_actions: [],
            errors: []
        };
        
        this.startMonitoring();
    }
    
    startMonitoring() {
        // Monitor page load performance
        window.addEventListener('load', () => {
            const timing = performance.timing;
            const loadTime = timing.loadEventEnd - timing.navigationStart;
            this.recordMetric('page_load_time', loadTime);
        });
        
        // Monitor API calls
        this.monitorAPICalls();
        
        // Monitor user interactions
        this.monitorUserInteractions();
        
        // Monitor errors
        window.addEventListener('error', (event) => {
            this.recordError(event.error);
        });
        
        // Monitor memory usage
        if (performance.memory) {
            setInterval(() => {
                this.recordMetric('memory_usage', performance.memory.usedJSHeapSize);
            }, 60000); // Every minute
        }
    }
    
    monitorAPICalls() {
        const originalFetch = window.fetch;
        window.fetch = async (...args) => {
            const start = performance.now();
            const response = await originalFetch(...args);
            const end = performance.now();
            
            const url = typeof args[0] === 'string' ? args[0] : args[0].url;
            this.recordAPITiming(url, end - start);
            
            return response;
        };
    }
    
    monitorUserInteractions() {
        document.addEventListener('click', (event) => {
            this.recordUserAction('click', {
                element: event.target.tagName,
                id: event.target.id,
                class: event.target.className,
                text: event.target.textContent?.substring(0, 50)
            });
        });
        
        document.addEventListener('input', (event) => {
            if (event.target.tagName === 'INPUT' || event.target.tagName === 'TEXTAREA') {
                this.recordUserAction('input', {
                    element: event.target.tagName,
                    id: event.target.id,
                    name: event.target.name,
                    value_length: event.target.value.length
                });
            }
        });
    }
    
    sendAnalytics() {
        // Send to analytics endpoint
        fetch('/api/analytics', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(this.metrics)
        });
        
        // Clear metrics
        this.metrics = {
            page_load_times: [],
            api_response_times: {},
            user_actions: [],
            errors: []
        };
    }
    
    // Performance optimizations
    optimizeImages() {
        // Lazy load images
        const images = document.querySelectorAll('img[data-src]');
        const imageObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const img = entry.target;
                    img.src = img.dataset.src;
                    observer.unobserve(img);
                }
            });
        });
        
        images.forEach(img => imageObserver.observe(img));
    }
    
    prefetchResources() {
        // Prefetch likely next pages
        const links = document.querySelectorAll('a[data-prefetch]');
        links.forEach(link => {
            link.addEventListener('mouseenter', () => {
                const prefetchLink = document.createElement('link');
                prefetchLink.rel = 'prefetch';
                prefetchLink.href = link.href;
                document.head.appendChild(prefetchLink);
            });
        });
    }
    
    implementVirtualScrolling() {
        // For long lists
        class VirtualScroll {
            constructor(container, items, itemHeight, renderItem) {
                this.container = container;
                this.items = items;
                this.itemHeight = itemHeight;
                this.renderItem = renderItem;
                this.visibleCount = Math.ceil(container.clientHeight / itemHeight);
                this.startIndex = 0;
                
                this.container.style.position = 'relative';
                this.container.style.height = `${items.length * itemHeight}px`;
                this.container.style.overflow = 'auto';
                
                this.render();
                this.container.addEventListener('scroll', () => this.render());
            }
            
            render() {
                const scrollTop = this.container.scrollTop;
                this.startIndex = Math.floor(scrollTop / this.itemHeight);
                
                // Clear container
                this.container.innerHTML = '';
                
                // Render visible items
                const fragment = document.createDocumentFragment();
                for (let i = 0; i < this.visibleCount; i++) {
                    const index = this.startIndex + i;
                    if (index >= this.items.length) break;
                    
                    const item = document.createElement('div');
                    item.style.position = 'absolute';
                    item.style.top = `${index * this.itemHeight}px`;
                    item.style.height = `${this.itemHeight}px`;
                    item.style.width = '100%';
                    
                    this.renderItem(item, this.items[index]);
                    fragment.appendChild(item);
                }
                
                this.container.appendChild(fragment);
            }
        }
        
        return VirtualScroll;
    }
}

// Accessibility enhancements
class AccessibilityManager {
    constructor() {
        this.init();
    }
    
    init() {
        // Keyboard navigation
        document.addEventListener('keydown', (e) => this.handleKeyboardNavigation(e));
        
        // Focus management
        this.manageFocus();
        
        // Screen reader announcements
        this.setupLiveRegions();
        
        // High contrast mode
        this.detectContrastPreferences();
        
        // Font size adjustments
        this.setupFontSizeControls();
    }
    
    handleKeyboardNavigation(event) {
        switch (event.key) {
            case 'Tab':
                // Ensure focus stays within modal if open
                if (document.querySelector('.modal.show')) {
                    this.trapFocus(event);
                }
                break;
                
            case 'Escape':
                // Close modal
                const modal = document.querySelector('.modal.show');
                if (modal) {
                    modal.querySelector('[data-dismiss="modal"]')?.click();
                }
                break;
                
            case 'Enter':
            case ' ':
                // Handle button activation
                if (event.target.tagName === 'BUTTON' || event.target.getAttribute('role') === 'button') {
                    event.preventDefault();
                    event.target.click();
                }
                break;
        }
    }
    
    trapFocus(event) {
        const modal = document.querySelector('.modal.show');
        const focusableElements = modal.querySelectorAll(
            'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
        );
        
        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];
        
        if (event.shiftKey && document.activeElement === firstElement) {
            event.preventDefault();
            lastElement.focus();
        } else if (!event.shiftKey && document.activeElement === lastElement) {
            event.preventDefault();
            firstElement.focus();
        }
    }
    
    setupLiveRegions() {
        // Create live region for announcements
        const liveRegion = document.createElement('div');
        liveRegion.setAttribute('aria-live', 'polite');
        liveRegion.setAttribute('aria-atomic', 'true');
        liveRegion.className = 'sr-only';
        document.body.appendChild(liveRegion);
        
        // Method to announce messages
        window.announceToScreenReader = (message, priority = 'polite') => {
            liveRegion.setAttribute('aria-live', priority);
            liveRegion.textContent = message;
            
            // Clear after announcement
            setTimeout(() => {
                liveRegion.textContent = '';
            }, 1000);
        };
    }
    
    setupFontSizeControls() {
        // Add font size controls to the page
        const fontSizeControls = document.createElement('div');
        fontSizeControls.className = 'accessibility-controls';
        fontSizeControls.innerHTML = `
            <button class="btn-font-smaller" aria-label="Decrease font size">A-</button>
            <button class="btn-font-reset" aria-label="Reset font size">A</button>
            <button class="btn-font-larger" aria-label="Increase font size">A+</button>
        `;
        
        document.body.appendChild(fontSizeControls);
        
        // Font size functionality
        let currentFontSize = 100;
        
        fontSizeControls.querySelector('.btn-font-smaller').addEventListener('click', () => {
            currentFontSize = Math.max(70, currentFontSize - 10);
            document.documentElement.style.fontSize = `${currentFontSize}%`;
            announceToScreenReader(`Font size decreased to ${currentFontSize}%`);
        });
        
        fontSizeControls.querySelector('.btn-font-reset').addEventListener('click', () => {
            currentFontSize = 100;
            document.documentElement.style.fontSize = '100%';
            announceToScreenReader('Font size reset to normal');
        });
        
        fontSizeControls.querySelector('.btn-font-larger').addEventListener('click', () => {
            currentFontSize = Math.min(150, currentFontSize + 10);
            document.documentElement.style.fontSize = `${currentFontSize}%`;
            announceToScreenReader(`Font size increased to ${currentFontSize}%`);
        });
    }
    
    enhanceForms() {
        // Add aria-labels and descriptions to all forms
        document.querySelectorAll('input, select, textarea').forEach((input) => {
            if (!input.id) {
                input.id = `input-${Math.random().toString(36).substr(2, 9)}`;
            }
            
            if (!input.getAttribute('aria-label') && !input.labels.length) {
                const placeholder = input.getAttribute('placeholder');
                if (placeholder) {
                    input.setAttribute('aria-label', placeholder);
                }
            }
            
            // Add error message container
            const errorContainer = document.createElement('div');
            errorContainer.className = 'error-message';
            errorContainer.id = `${input.id}-error`;
            errorContainer.setAttribute('aria-live', 'polite');
            input.parentNode.appendChild(errorContainer);
        });
    }
}

// Export modules for use
window.NUSTConnect = {
    StudyGroupCollaboration,
    AIStudyAssistant,
    IntelligentSearch,
    PerformanceMonitor,
    AccessibilityManager,
    
    // Utility functions
    formatCurrency: (amount) => `$${parseFloat(amount).toFixed(2)}`,
    formatDate: (date) => new Date(date).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    }),
    
    // Security functions
    sanitizeInput: (input) => {
        const div = document.createElement('div');
        div.textContent = input;
        return div.innerHTML;
    },
    
    // Validation functions
    validateEmail: (email) => {
        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    },
    
    validatePhone: (phone) => {
        const re = /^\+?[\d\s\-\(\)]{10,}$/;
        return re.test(phone);
    }
};