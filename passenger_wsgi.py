import sys
import os

# Add the current directory to the Python path
sys.path.insert(0, os.path.dirname(__file__))

# Import the Flask app
from app import app as application

# Ensure the app is in production mode
if __name__ != '__main__':
    application.config['DEBUG'] = False
