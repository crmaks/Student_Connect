from flask import Flask, render_template, request, jsonify, session, redirect, url_for, flash
from flask_sqlalchemy import SQLAlchemy
from flask_login import LoginManager, UserMixin, login_user, login_required, logout_user, current_user
from werkzeug.security import generate_password_hash, check_password_hash
from werkzeug.utils import secure_filename
import os
from datetime import datetime
import requests

app = Flask(__name__)
app.config.from_object('config')

db = SQLAlchemy(app)
login_manager = LoginManager(app)
login_manager.login_view = 'login'

# Import models after db is created
from models import User, ChatMessage, ChatRoom, MarketplaceProduct, Accommodation, PrintJob, CoinTransaction

@login_manager.user_loader
def load_user(user_id):
    return User.query.get(int(user_id))

# Routes
@app.route('/')
def index():
    return render_template('index.html')

@app.route('/login', methods=['GET', 'POST'])
def login():
    if request.method == 'POST':
        email = request.form.get('email')
        password = request.form.get('password')

        user = User.query.filter_by(email=email).first()
        if user and check_password_hash(user.password_hash, password):
            login_user(user)
            return redirect(url_for('dashboard'))
        flash('Invalid email or password')
    return render_template('login.html')

@app.route('/register', methods=['GET', 'POST'])
def register():
    if request.method == 'POST':
        email = request.form.get('email')
        password = request.form.get('password')
        full_name = request.form.get('full_name')

        if User.query.filter_by(email=email).first():
            flash('Email already registered')
            return redirect(url_for('register'))

        user = User(email=email, password_hash=generate_password_hash(password), full_name=full_name)
        db.session.add(user)
        db.session.commit()

        login_user(user)
        return redirect(url_for('dashboard'))
    return render_template('register.html')

@app.route('/dashboard')
@login_required
def dashboard():
    return render_template('dashboard.html')

@app.route('/chat')
@login_required
def chat():
    rooms = ChatRoom.query.all()
    return render_template('chat.html', rooms=rooms)

@app.route('/api/chat/send', methods=['POST'])
@login_required
def send_message():
    room_id = request.form.get('room_id')
    message = request.form.get('message')

    msg = ChatMessage(room_id=room_id, user_id=current_user.id, message=message)
    db.session.add(msg)
    db.session.commit()

    # Award coins for participation
    award_coins(current_user.id, 'chat_participation', 10)

    return jsonify({'success': True})

@app.route('/api/chat/messages/<int:room_id>')
@login_required
def get_messages(room_id):
    last_id = request.args.get('last_id', 0, type=int)
    messages = ChatMessage.query.filter(ChatMessage.room_id == room_id, ChatMessage.id > last_id)\
        .join(User).add_columns(User.full_name, User.profile_pic)\
        .order_by(ChatMessage.created_at.asc()).limit(50).all()

    message_list = []
    for msg, full_name, profile_pic in messages:
        message_list.append({
            'id': msg.id,
            'user_id': msg.user_id,
            'full_name': full_name,
            'profile_pic': profile_pic,
            'message': msg.message,
            'created_at': msg.created_at.isoformat()
        })

    return jsonify(message_list)

@app.route('/marketplace')
@login_required
def marketplace():
    products = MarketplaceProduct.query.filter_by(status='active').all()
    return render_template('marketplace.html', products=products)

@app.route('/api/marketplace/list', methods=['POST'])
@login_required
def list_product():
    title = request.form.get('title')
    description = request.form.get('description')
    price = request.form.get('price')
    category = request.form.get('category')
    delivery_option = request.form.get('delivery_option')

    image_path = ''
    if 'product_image' in request.files:
        file = request.files['product_image']
        if file.filename != '':
            filename = secure_filename(file.filename)
            file.save(os.path.join(app.config['UPLOAD_FOLDER'], 'products', filename))
            image_path = f"uploads/products/{filename}"

    product = MarketplaceProduct(
        user_id=current_user.id,
        title=title,
        description=description,
        price=price,
        category=category,
        image_path=image_path,
        delivery_option=delivery_option
    )
    db.session.add(product)
    db.session.commit()

    return jsonify({'success': True, 'message': 'Product listed successfully'})

@app.route('/accommodations')
@login_required
def accommodations():
    accommodations = Accommodation.query.all()
    return render_template('accommodations.html', accommodations=accommodations)

@app.route('/api/accommodations')
@login_required
def get_accommodations():
    query = Accommodation.query

    if 'min_price' in request.args:
        query = query.filter(Accommodation.price >= float(request.args['min_price']))
    if 'max_price' in request.args:
        query = query.filter(Accommodation.price <= float(request.args['max_price']))
    if 'type' in request.args:
        query = query.filter(Accommodation.type == request.args['type'])

    accommodations = query.order_by(Accommodation.created_at.desc()).limit(20).all()

    acc_list = []
    for acc in accommodations:
        acc_list.append({
            'id': acc.id,
            'title': acc.title,
            'description': acc.description,
            'price': acc.price,
            'type': acc.type,
            'bedrooms': acc.bedrooms,
            'bathrooms': acc.bathrooms,
            'latitude': acc.latitude,
            'longitude': acc.longitude,
            'image_path': acc.image_path
        })

    return jsonify(acc_list)

@app.route('/printing')
@login_required
def printing():
    return render_template('printing.html')

@app.route('/api/print/submit', methods=['POST'])
@login_required
def submit_print_job():
    print_type = request.form.get('print_type')
    copies = int(request.form.get('copies'))
    paper_size = request.form.get('paper_size')
    color_option = request.form.get('color_option')

    file_path = ''
    if 'print_file' in request.files:
        file = request.files['print_file']
        if file.filename != '':
            filename = secure_filename(file.filename)
            file.save(os.path.join(app.config['UPLOAD_FOLDER'], 'print_jobs', filename))
            file_path = f"uploads/print_jobs/{filename}"

    cost = calculate_print_cost(print_type, copies, paper_size, color_option)

    print_job = PrintJob(
        user_id=current_user.id,
        file_path=file_path,
        print_type=print_type,
        copies=copies,
        paper_size=paper_size,
        color_option=color_option,
        cost=cost
    )
    db.session.add(print_job)
    db.session.commit()

    # Deduct from user's balance
    update_user_balance(current_user.id, -cost)

    return jsonify({
        'success': True,
        'message': 'Print job submitted successfully',
        'job_id': print_job.id,
        'cost': cost
    })

@app.route('/api/ai/query', methods=['POST'])
@login_required
def ai_query():
    query = request.form.get('query')
    response = get_ai_response(query)
    return jsonify({'success': True, 'response': response})

@app.route('/api/ai/assistant', methods=['POST'])
@login_required
def ai_assistant():
    data = request.get_json()
    query = data.get('query')
    response = get_ai_response(query)
    return jsonify({'response': response})

@app.route('/api/ai/print-optimize', methods=['POST'])
@login_required
def ai_print_optimize():
    data = request.get_json()
    # Assume data has print details
    suggested_cost = 0.05  # Example
    return jsonify({'suggested_cost': suggested_cost})

@app.route('/api/user/profile', methods=['GET'])
@login_required
def user_profile():
    return jsonify({
        'id': current_user.id,
        'full_name': current_user.full_name,
        'email': current_user.email,
        'profile_pic': current_user.profile_pic or '',
        'coins': get_user_coins(current_user.id)
    })

@app.route('/api/coins/award', methods=['POST'])
@login_required
def award_coins_api():
    activity = request.form.get('activity')
    coins = award_coins(current_user.id, activity)
    total_coins = get_user_coins(current_user.id)
    return jsonify({
        'success': True,
        'coins_awarded': coins,
        'total_coins': total_coins
    })

# Helper functions
def award_coins(user_id, activity, custom_amount=None):
    coin_values = {
        'chat_participation': 10,
        'survey_completed': 50,
        'product_purchased': 5,  # per dollar
        'product_sold': 10,
        'accommodation_listed': 20,
        'daily_login': 5,
        'referral': 200
    }

    coins = custom_amount or coin_values.get(activity, 0)

    if coins > 0:
        # Check if already awarded today for daily activities
        if activity in ['chat_participation', 'daily_login']:
            today = datetime.utcnow().date()
            existing = CoinTransaction.query.filter(
                CoinTransaction.user_id == user_id,
                CoinTransaction.activity == activity,
                db.func.date(CoinTransaction.created_at) == today
            ).first()
            if existing:
                return 0

        transaction = CoinTransaction(user_id=user_id, activity=activity, coins=coins)
        db.session.add(transaction)
        db.session.commit()
        return coins
    return 0

def calculate_print_cost(print_type, copies, paper_size, color_option):
    base_costs = {
        'document': 0.10,
        'photo': 0.50,
        'poster': 5.00,
        'thesis': 15.00
    }

    cost = base_costs.get(print_type, 0.10)

    if color_option == 'color' and print_type != 'photo':
        cost *= 5

    if paper_size == 'A3' and print_type == 'document':
        cost *= 2

    return cost * copies

def get_ai_response(query):
    responses = {
        'print': 'Printing services are available at the Library (Station 1-5), Computer Lab (Ground Floor), and Student Center. Black & White costs $0.10/page, Color $0.50/page.',
        'accommodation': 'Student accommodation listings are verified by the NUST Housing Office. Always view properties in person before making payments. Recommended areas: Campus View, Student Village, and University Gardens.',
        'coins': 'You can earn Grab Coins by: 1) Participating in chatrooms (10 coins/day), 2) Completing surveys (50-100 coins), 3) Marketplace transactions (5 coins/$ spent), 4) Referring friends (200 coins each).',
        'marketplace': 'To sell items: Go to Marketplace → List an Item → Upload photos → Set price → Choose delivery/pickup option. Always meet in safe campus areas for transactions.',
        'chatroom': 'Chatrooms are moderated by student volunteers. Please follow community guidelines: Be respectful, no spam, and keep conversations relevant to the room topic.',
        'vendor': 'Vendors can register at the Vendor Portal. Requirements: Valid business license, NUST affiliation, and product/service relevant to students. Contact vendor@nustconnect.edu for details.',
        'default': 'I\'m the NUST Student Connect AI assistant. I can help with: printing services, accommodation, Grab Coins, marketplace, chatrooms, and vendor information. What specific question do you have?'
    }

    query_lower = query.lower()

    for key, response in responses.items():
        if key != 'default' and key in query_lower:
            return response

    return responses['default']

def get_user_coins(user_id):
    transactions = CoinTransaction.query.filter_by(user_id=user_id).all()
    return sum(t.coins for t in transactions)

def update_user_balance(user_id, amount):
    # This would update a balance field in User model if it existed
    pass

@app.cli.command('seed')
def seed_command():
    """Seed the database with sample data."""
    from seed import seed
    seed()

if __name__ == '__main__':
    app.run(debug=True)
