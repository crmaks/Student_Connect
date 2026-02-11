import requests
import random
from werkzeug.security import generate_password_hash
from datetime import datetime, timedelta
from app import app, db
from models import User, ChatRoom, ChatMessage, MarketplaceProduct, Accommodation, PrintJob, CoinTransaction

def seed_users():
    if User.query.count() > 0:
        print("Users already seeded. Skipping...")
        return

    # Fetch users from JSONPlaceholder
    response = requests.get('https://jsonplaceholder.typicode.com/users')
    users_data = response.json()

    for user_data in users_data[:10]:  # Limit to 10 users
        email = user_data['email']
        full_name = user_data['name']
        password_hash = generate_password_hash('password123')  # Default password
        coins = random.randint(0, 100)

        user = User(email=email, password_hash=password_hash, full_name=full_name, coins=coins)
        db.session.add(user)

    db.session.commit()
    print("Seeded users.")

def seed_chat_rooms():
    if ChatRoom.query.count() > 0:
        print("Chat rooms already seeded. Skipping...")
        return

    rooms = [
        {'name': 'General', 'description': 'General discussion'},
        {'name': 'Accommodation', 'description': 'Talk about housing'},
        {'name': 'Marketplace', 'description': 'Buy and sell'},
        {'name': 'Printing', 'description': 'Printing services'},
        {'name': 'Study Groups', 'description': 'Group study chats'}
    ]

    for room_data in rooms:
        room = ChatRoom(name=room_data['name'], description=room_data['description'])
        db.session.add(room)

    db.session.commit()
    print("Seeded chat rooms.")

def seed_chat_messages():
    if ChatMessage.query.count() > 0:
        print("Chat messages already seeded. Skipping...")
        return

    users = User.query.all()
    rooms = ChatRoom.query.all()

    if not users or not rooms:
        print("No users or rooms to seed messages. Skipping...")
        return

    sample_messages = [
        "Hello everyone!",
        "How's it going?",
        "Anyone interested in sharing notes?",
        "Looking for accommodation near campus.",
        "Selling a laptop, DM me.",
        "Printing services are great here.",
        "Study group for CS101?",
        "NUST rocks!",
        "Need help with assignments.",
        "Party at the student center!"
    ]

    for _ in range(50):  # 50 messages
        user = random.choice(users)
        room = random.choice(rooms)
        message = random.choice(sample_messages)
        created_at = datetime.utcnow() - timedelta(days=random.randint(0, 30))

        msg = ChatMessage(room_id=room.id, user_id=user.id, message=message, created_at=created_at)
        db.session.add(msg)

    db.session.commit()
    print("Seeded chat messages.")

def seed_marketplace_products():
    if MarketplaceProduct.query.count() > 0:
        print("Marketplace products already seeded. Skipping...")
        return

    users = User.query.all()
    if not users:
        print("No users to seed products. Skipping...")
        return

    # Fetch products from FakeStoreAPI
    response = requests.get('https://fakestoreapi.com/products')
    products_data = response.json()

    categories = ['electronics', 'clothing', 'books', 'food', 'other']

    for product_data in products_data[:20]:  # Limit to 20
        user = random.choice(users)
        title = product_data['title']
        description = product_data['description']
        price = float(product_data['price'])
        category = random.choice(categories)
        delivery_option = random.choice(['pickup', 'delivery'])

        product = MarketplaceProduct(
            user_id=user.id,
            title=title,
            description=description,
            price=price,
            category=category,
            delivery_option=delivery_option
        )
        db.session.add(product)

    db.session.commit()
    print("Seeded marketplace products.")

def seed_accommodations():
    if Accommodation.query.count() > 0:
        print("Accommodations already seeded. Skipping...")
        return

    users = User.query.all()
    if not users:
        print("No users to seed accommodations. Skipping...")
        return

    types = ['apartment', 'room', 'house']
    sample_titles = [
        "Cozy Room Near Campus",
        "Spacious Apartment",
        "Student House Share",
        "Modern Dorm Alternative",
        "Affordable Housing"
    ]

    for _ in range(10):
        user = random.choice(users)
        title = random.choice(sample_titles)
        description = f"A nice place for students. {random.randint(1,3)} bedrooms, {random.randint(1,2)} bathrooms."
        price = random.randint(500, 2000)
        acc_type = random.choice(types)
        bedrooms = random.randint(1, 4)
        bathrooms = random.randint(1, 2)
        latitude = random.uniform(-90, 90)  # Fake coords
        longitude = random.uniform(-180, 180)

        acc = Accommodation(
            user_id=user.id,
            title=title,
            description=description,
            price=price,
            type=acc_type,
            bedrooms=bedrooms,
            bathrooms=bathrooms,
            latitude=latitude,
            longitude=longitude
        )
        db.session.add(acc)

    db.session.commit()
    print("Seeded accommodations.")

def seed_print_jobs():
    if PrintJob.query.count() > 0:
        print("Print jobs already seeded. Skipping...")
        return

    users = User.query.all()
    if not users:
        print("No users to seed print jobs. Skipping...")
        return

    print_types = ['document', 'photo', 'poster', 'thesis']
    paper_sizes = ['A4', 'A3']
    color_options = ['bw', 'color']

    for _ in range(15):
        user = random.choice(users)
        print_type = random.choice(print_types)
        copies = random.randint(1, 10)
        paper_size = random.choice(paper_sizes)
        color_option = random.choice(color_options)
        cost = random.uniform(5, 50)
        status = random.choice(['pending', 'completed', 'cancelled'])
        created_at = datetime.utcnow() - timedelta(days=random.randint(0, 30))

        job = PrintJob(
            user_id=user.id,
            print_type=print_type,
            copies=copies,
            paper_size=paper_size,
            color_option=color_option,
            cost=cost,
            status=status,
            created_at=created_at
        )
        db.session.add(job)

    db.session.commit()
    print("Seeded print jobs.")

def seed_coin_transactions():
    if CoinTransaction.query.count() > 0:
        print("Coin transactions already seeded. Skipping...")
        return

    users = User.query.all()
    if not users:
        print("No users to seed transactions. Skipping...")
        return

    activities = ['chat_participation', 'survey_completed', 'product_purchased', 'product_sold', 'accommodation_listed', 'daily_login', 'referral']

    for _ in range(50):
        user = random.choice(users)
        activity = random.choice(activities)
        coins = random.randint(5, 200)
        created_at = datetime.utcnow() - timedelta(days=random.randint(0, 30))

        trans = CoinTransaction(
            user_id=user.id,
            activity=activity,
            coins=coins,
            created_at=created_at
        )
        db.session.add(trans)

    db.session.commit()
    print("Seeded coin transactions.")

def seed():
    with app.app_context():
        db.create_all()  # Ensure tables exist
        seed_users()
        seed_chat_rooms()
        seed_chat_messages()
        seed_marketplace_products()
        seed_accommodations()
        seed_print_jobs()
        seed_coin_transactions()
        print("Seeding completed!")

if __name__ == '__main__':
    seed()
