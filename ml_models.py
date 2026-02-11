# ml_models.py - Machine Learning models for recommendations and predictions
import numpy as np
import pandas as pd
import tensorflow as tf
from tensorflow import keras
from sklearn.preprocessing import LabelEncoder, StandardScaler
from sklearn.cluster import KMeans
from sklearn.decomposition import PCA
import joblib
import pickle

class StudentRecommendationSystem:
    def __init__(self):
        self.collaborative_model = None
        self.content_model = None
        self.hybrid_model = None
        self.user_embeddings = None
        self.item_embeddings = None
        
    def build_collaborative_filtering(self, interactions_df):
        """Matrix factorization for recommendations"""
        # Prepare data
        user_encoder = LabelEncoder()
        item_encoder = LabelEncoder()
        
        interactions_df['user_id_encoded'] = user_encoder.fit_transform(interactions_df['user_id'])
        interactions_df['item_id_encoded'] = item_encoder.fit_transform(interactions_df['item_id'])
        
        n_users = len(user_encoder.classes_)
        n_items = len(item_encoder.classes_)
        
        # Build neural collaborative filtering model
        user_input = keras.Input(shape=(1,), name='user_input')
        item_input = keras.Input(shape=(1,), name='item_input')
        
        user_embedding = keras.layers.Embedding(n_users, 50, name='user_embedding')(user_input)
        item_embedding = keras.layers.Embedding(n_items, 50, name='item_embedding')(item_input)
        
        user_vec = keras.layers.Flatten()(user_embedding)
        item_vec = keras.layers.Flatten()(item_embedding)
        
        concat = keras.layers.Concatenate()([user_vec, item_vec])
        dense1 = keras.layers.Dense(128, activation='relu')(concat)
        dropout1 = keras.layers.Dropout(0.2)(dense1)
        dense2 = keras.layers.Dense(64, activation='relu')(dropout1)
        dropout2 = keras.layers.Dropout(0.2)(dense2)
        output = keras.layers.Dense(1, activation='sigmoid')(dropout2)
        
        self.collaborative_model = keras.Model([user_input, item_input], output)
        self.collaborative_model.compile(
            optimizer='adam',
            loss='binary_crossentropy',
            metrics=['accuracy', keras.metrics.AUC()]
        )
        
        return self.collaborative_model
    
    def build_content_based_filtering(self, item_features, user_features):
        """Content-based recommendation using item attributes"""
        # Use cosine similarity or neural networks
        item_features_normalized = StandardScaler().fit_transform(item_features)
        user_features_normalized = StandardScaler().fit_transform(user_features)
        
        # Build neural network for content-based filtering
        self.content_model = keras.Sequential([
            keras.layers.Dense(256, activation='relu', input_shape=(item_features.shape[1],)),
            keras.layers.Dropout(0.3),
            keras.layers.Dense(128, activation='relu'),
            keras.layers.Dropout(0.2),
            keras.layers.Dense(64, activation='relu'),
            keras.layers.Dense(user_features.shape[1], activation='linear')
        ])
        
        self.content_model.compile(
            optimizer='adam',
            loss='cosine_similarity',
            metrics=['mse']
        )
        
        return self.content_model
    
    def hybrid_recommendation(self, user_id, top_n=10):
        """Combine collaborative and content-based filtering"""
        collaborative_scores = self.get_collaborative_scores(user_id)
        content_scores = self.get_content_scores(user_id)
        
        # Weighted combination
        hybrid_scores = 0.6 * collaborative_scores + 0.4 * content_scores
        
        # Add diversity and serendipity
        hybrid_scores = self.add_diversity(hybrid_scores, user_id)
        
        # Get top N recommendations
        top_items = np.argsort(hybrid_scores)[-top_n:][::-1]
        
        return top_items
    
    def session_based_recommendations(self, session_sequence):
        """GRU-based session recommendations"""
        model = keras.Sequential([
            keras.layers.Embedding(input_dim=10000, output_dim=128),
            keras.layers.GRU(128, return_sequences=True),
            keras.layers.GRU(64),
            keras.layers.Dense(64, activation='relu'),
            keras.layers.Dropout(0.2),
            keras.layers.Dense(10000, activation='softmax')
        ])
        
        model.compile(
            optimizer='adam',
            loss='categorical_crossentropy',
            metrics=['accuracy']
        )
        
        return model
    
    def contextual_bandit(self, user_context, items):
        """Multi-armed bandit for personalized recommendations"""
        # Thompson Sampling implementation
        alpha = np.ones(len(items))  # Success counts
        beta = np.ones(len(items))   # Failure counts
        
        for _ in range(1000):  # Exploration phase
            sampled_means = np.random.beta(alpha, beta)
            chosen_item = np.argmax(sampled_means)
            
            # Simulate reward (in production, use actual user feedback)
            reward = self.simulate_reward(user_context, items[chosen_item])
            
            # Update parameters
            if reward:
                alpha[chosen_item] += 1
            else:
                beta[chosen_item] += 1
        
        # Exploitation: choose best item
        final_choice = np.argmax(alpha / (alpha + beta))
        return items[final_choice]

class AcademicPerformancePredictor:
    def __init__(self):
        self.performance_model = None
        self.at_risk_model = None
        self.intervention_model = None
        
    def predict_student_performance(self, student_features):
        """Predict student grades and performance"""
        # Feature engineering
        features = self.extract_academic_features(student_features)
        
        # Build LSTM for time series prediction
        model = keras.Sequential([
            keras.layers.LSTM(64, return_sequences=True, input_shape=(None, features.shape[1])),
            keras.layers.Dropout(0.2),
            keras.layers.LSTM(32),
            keras.layers.Dropout(0.2),
            keras.layers.Dense(16, activation='relu'),
            keras.layers.Dense(1, activation='sigmoid')  # Probability of success
        ])
        
        model.compile(
            optimizer='adam',
            loss='binary_crossentropy',
            metrics=['accuracy', keras.metrics.AUC()]
        )
        
        self.performance_model = model
        return model
    
    def identify_at_risk_students(self, student_data):
        """Identify students at risk of dropping out"""
        # Cluster students using K-means
        kmeans = KMeans(n_clusters=3, random_state=42)
        clusters = kmeans.fit_predict(student_data)
        
        # Identify at-risk cluster
        cluster_centers = kmeans.cluster_centers_
        at_risk_cluster = np.argmin(np.mean(cluster_centers, axis=1))
        
        at_risk_students = np.where(clusters == at_risk_cluster)[0]
        
        # Build predictive model for early warning
        X = student_data
        y = (clusters == at_risk_cluster).astype(int)
        
        self.at_risk_model = keras.Sequential([
            keras.layers.Dense(128, activation='relu', input_shape=(X.shape[1],)),
            keras.layers.Dropout(0.3),
            keras.layers.Dense(64, activation='relu'),
            keras.layers.Dropout(0.2),
            keras.layers.Dense(32, activation='relu'),
            keras.layers.Dense(1, activation='sigmoid')
        ])
        
        self.at_risk_model.compile(
            optimizer='adam',
            loss='binary_crossentropy',
            metrics=['accuracy']
        )
        
        return at_risk_students
    
    def recommend_interventions(self, student_id, risk_factors):
        """Recommend personalized interventions"""
        interventions = {
            'tutoring': 0,
            'counseling': 0,
            'study_group': 0,
            'time_management': 0,
            'financial_aid': 0
        }
        
        # Rule-based recommendations
        if risk_factors.get('low_grades'):
            interventions['tutoring'] += 0.4
            interventions['study_group'] += 0.3
            
        if risk_factors.get('low_attendance'):
            interventions['counseling'] += 0.5
            interventions['time_management'] += 0.4
            
        if risk_factors.get('financial_stress'):
            interventions['financial_aid'] += 0.8
            interventions['counseling'] += 0.3
            
        # ML-based optimization
        intervention_model = self.build_intervention_model()
        optimal_interventions = intervention_model.predict([risk_factors])
        
        # Combine rule-based and ML-based
        combined = {k: 0.6 * interventions[k] + 0.4 * optimal_interventions[k] 
                   for k in interventions}
        
        return sorted(combined.items(), key=lambda x: x[1], reverse=True)[:3]
    
    def build_intervention_model(self):
        """Deep Q-Learning for intervention optimization"""
        # Reinforcement learning for intervention strategies
        model = keras.Sequential([
            keras.layers.Dense(128, activation='relu', input_shape=(5,)),  # 5 risk factors
            keras.layers.Dropout(0.3),
            keras.layers.Dense(64, activation='relu'),
            keras.layers.Dropout(0.2),
            keras.layers.Dense(32, activation='relu'),
            keras.layers.Dense(5, activation='softmax')  # 5 intervention types
        ])
        
        self.intervention_model = model
        return model

class MarketplaceDemandPredictor:
    def __init__(self):
        self.demand_model = None
        self.price_model = None
        self.trend_model = None
        
    def predict_marketplace_demand(self, historical_data, seasonality=True):
        """Predict demand for marketplace items"""
        # Time series forecasting with Prophet or LSTM
        if seasonality:
            # Use Facebook Prophet for seasonal trends
            from prophet import Prophet
            
            prophet_data = pd.DataFrame({
                'ds': historical_data.index,
                'y': historical_data['demand']
            })
            
            model = Prophet(
                yearly_seasonality=True,
                weekly_seasonality=True,
                daily_seasonality=False,
                changepoint_prior_scale=0.05
            )
            
            model.fit(prophet_data)
            
            # Create future dataframe
            future = model.make_future_dataframe(periods=30)
            forecast = model.predict(future)
            
            return forecast[['ds', 'yhat', 'yhat_lower', 'yhat_upper']]
        else:
            # Use LSTM for non-seasonal data
            self.demand_model = self.build_lstm_model(historical_data)
            return self.demand_model
    
    def optimize_pricing(self, product_features, competitor_prices):
        """Dynamic pricing optimization"""
        # Deep reinforcement learning for pricing
        state_size = len(product_features) + len(competitor_prices)
        
        model = keras.Sequential([
            keras.layers.Dense(256, activation='relu', input_shape=(state_size,)),
            keras.layers.Dropout(0.3),
            keras.layers.Dense(128, activation='relu'),
            keras.layers.Dropout(0.2),
            keras.layers.Dense(64, activation='relu'),
            keras.layers.Dense(1, activation='linear')  # Price output
        ])
        
        self.price_model = model
        return model
    
    def detect_trending_items(self, real_time_data):
        """Real-time trend detection"""
        # Use streaming algorithms for trend detection
        from river import anomaly, compose, preprocessing, stats
        
        # Initialize HalfSpaceTrees for anomaly detection
        hot_st = anomaly.HalfSpaceTrees(
            n_trees=10,
            height=15,
            window_size=250,
            seed=42
        )
        
        # Detect spikes in item views/purchases
        trending_items = []
        for item_id, metrics in real_time_data.items():
            score = hot_st.score_one(metrics)
            if score > 0.7:  # Trending threshold
                trending_items.append(item_id)
        
        return trending_items
    
    def recommend_pricing_strategy(self, product_category, season, student_demographics):
        """AI-powered pricing recommendations"""
        # Ensemble of models
        strategies = {
            'penetration_pricing': 0,
            'premium_pricing': 0,
            'bundle_pricing': 0,
            'dynamic_pricing': 0,
            'freemium': 0
        }
        
        # Analyze market conditions
        market_analysis = self.analyze_market_conditions(product_category)
        
        # Student affordability analysis
        affordability = self.analyze_student_affordability(student_demographics)
        
        # Competition analysis
        competition = self.analyze_competition(product_category)
        
        # Calculate strategy scores
        if market_analysis['growth_rate'] > 0.1 and affordability['average'] > 50:
            strategies['premium_pricing'] += 0.4
            
        if competition['intensity'] > 0.7:
            strategies['penetration_pricing'] += 0.6
            
        if season in ['exam', 'start_semester']:
            strategies['bundle_pricing'] += 0.5
            
        if product_category in ['textbooks', 'notes']:
            strategies['freemium'] += 0.8
            
        # Dynamic pricing for high-demand items
        if market_analysis['demand_variability'] > 0.3:
            strategies['dynamic_pricing'] += 0.7
        
        return max(strategies, key=strategies.get)

class ChatbotNLP:
    def __init__(self):
        self.intent_classifier = None
        self.entity_recognizer = None
        self.sentiment_analyzer = None
        self.response_generator = None
        
    def build_intent_classifier(self, training_data):
        """BERT-based intent classification"""
        from transformers import BertTokenizer, TFBertForSequenceClassification
        
        tokenizer = BertTokenizer.from_pretrained('bert-base-uncased')
        model = TFBertForSequenceClassification.from_pretrained(
            'bert-base-uncased', 
            num_labels=len(training_data['intents'])
        )
        
        # Tokenize training data
        inputs = tokenizer(
            training_data['texts'],
            padding=True,
            truncation=True,
            max_length=128,
            return_tensors='tf'
        )
        
        # Train model
        model.compile(
            optimizer=keras.optimizers.Adam(learning_rate=2e-5),
            loss=keras.losses.SparseCategoricalCrossentropy(from_logits=True),
            metrics=['accuracy']
        )
        
        self.intent_classifier = model
        return model
    
    def build_entity_recognizer(self):
        """Named Entity Recognition for student queries"""
        # Use spaCy or custom NER model
        import spacy
        
        nlp = spacy.load('en_core_web_sm')
        
        # Add custom entities for NUST context
        ruler = nlp.add_pipe('entity_ruler')
        patterns = [
            {"label": "COURSE", "pattern": [{"LOWER": "cs"}, {"IS_DIGIT": True}]},
            {"label": "BUILDING", "pattern": [{"LOWER": "library"}]},
            {"label": "SERVICE", "pattern": [{"LOWER": "printing"}]},
            {"label": "DEPARTMENT", "pattern": [{"LOWER": "computer"}, {"LOWER": "science"}]}
        ]
        ruler.add_patterns(patterns)
        
        self.entity_recognizer = nlp
        return nlp
    
    def sentiment_analysis(self, text):
        """Analyze sentiment of chat messages"""
        from transformers import pipeline
        
        sentiment_pipeline = pipeline(
            "sentiment-analysis",
            model="distilbert-base-uncased-finetuned-sst-2-english"
        )
        
        result = sentiment_pipeline(text)[0]
        return result
    
    def generate_response(self, intent, entities, context):
        """GPT-based response generation"""
        from transformers import pipeline
        
        generator = pipeline(
            'text-generation',
            model='gpt2',
            tokenizer='gpt2'
        )
        
        prompt = f"""
        Context: Student chat assistant at NUST University
        Intent: {intent}
        Entities: {entities}
        Previous context: {context}
        
        Generate a helpful, friendly response:
        """
        
        response = generator(
            prompt,
            max_length=100,
            num_return_sequences=1,
            temperature=0.7,
            top_p=0.9
        )
        
        return response[0]['generated_text']
    
    def emotional_support_detector(self, conversation_history):
        """Detect when students need emotional support"""
        # Analyze for signs of stress, anxiety, depression
        keywords = {
            'stress': ['stress', 'overwhelmed', 'pressure', 'burnout'],
            'anxiety': ['anxious', 'worry', 'nervous', 'panic'],
            'depression': ['depressed', 'sad', 'hopeless', 'lonely']
        }
        
        scores = {k: 0 for k in keywords}
        
        for message in conversation_history[-10:]:  # Last 10 messages
            text = message['text'].lower()
            for category, words in keywords.items():
                for word in words:
                    if word in text:
                        scores[category] += 1
        
        # Check if threshold reached
        if any(score >= 3 for score in scores.values()):
            return self.suggest_support_resources(max(scores, key=scores.get))
        
        return None

# Save and load models
def save_models():
    models = {
        'recommendation': StudentRecommendationSystem(),
        'performance': AcademicPerformancePredictor(),
        'marketplace': MarketplaceDemandPredictor(),
        'chatbot': ChatbotNLP()
    }
    
    for name, model in models.items():
        joblib.dump(model, f'models/{name}_model.pkl')
    
    print("Models saved successfully")

def load_models():
    models = {}
    
    for name in ['recommendation', 'performance', 'marketplace', 'chatbot']:
        try:
            models[name] = joblib.load(f'models/{name}_model.pkl')
        except FileNotFoundError:
            print(f"Model {name} not found, training new one...")
            models[name] = train_new_model(name)
    
    return models