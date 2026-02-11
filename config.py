import os

class Config:
    SECRET_KEY = os.environ.get('SECRET_KEY') or 'your-secret-key-here'
    SQLALCHEMY_DATABASE_URI = os.environ.get('DATABASE_URL') or 'sqlite:///nust_student_connect.db'
    SQLALCHEMY_TRACK_MODIFICATIONS = False
    UPLOAD_FOLDER = os.path.join(os.getcwd(), 'uploads')
    
    # Create upload folders if they don't exist
    os.makedirs(os.path.join(UPLOAD_FOLDER, 'products'), exist_ok=True)
    os.makedirs(os.path.join(UPLOAD_FOLDER, 'print_jobs'), exist_ok=True)
