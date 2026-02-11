# blockchain_integration.py - Blockchain for certificates and transactions
from web3 import Web3
from eth_account import Account
import json
import hashlib
import ipfshttpclient
from datetime import datetime
import uuid

class NUSTBlockchain:
    def __init__(self, network='testnet'):
        self.network = network
        self.web3 = self.connect_to_network()
        self.account = self.load_or_create_account()
        self.contracts = self.load_contracts()
        
    def connect_to_network(self):
        """Connect to Ethereum network"""
        if self.network == 'mainnet':
            # Connect to mainnet (for production)
            provider_url = 'https://mainnet.infura.io/v3/YOUR_INFURA_KEY'
        elif self.network == 'testnet':
            # Connect to Goerli testnet
            provider_url = 'https://goerli.infura.io/v3/YOUR_INFURA_KEY'
        else:
            # Local development
            provider_url = 'http://127.0.0.1:8545'
        
        web3 = Web3(Web3.HTTPProvider(provider_url))
        
        if not web3.isConnected():
            raise ConnectionError(f"Failed to connect to {self.network}")
        
        return web3
    
    def load_or_create_account(self):
        """Load existing account or create new one"""
        try:
            # Try to load from encrypted keystore
            with open('wallet/keystore.json', 'r') as f:
                encrypted = json.load(f)
            
            password = self.get_wallet_password()
            account = Account.from_key(self.web3.eth.account.decrypt(encrypted, password))
        except FileNotFoundError:
            # Create new account
            account = Account.create()
            self.save_account(account)
        
        return account
    
    def load_contracts(self):
        """Load deployed smart contracts"""
        contracts = {}
        
        # Certificate Contract
        with open('contracts/CertificateContract.json', 'r') as f:
            cert_abi = json.load(f)['abi']
        
        cert_address = '0x...'  # Deployed contract address
        contracts['certificate'] = self.web3.eth.contract(
            address=cert_address,
            abi=cert_abi
        )
        
        # Marketplace Contract
        with open('contracts/MarketplaceContract.json', 'r') as f:
            marketplace_abi = json.load(f)['abi']
        
        marketplace_address = '0x...'
        contracts['marketplace'] = self.web3.eth.contract(
            address=marketplace_address,
            abi=marketplace_abi
        )
        
        # Coin Contract (ERC-20)
        with open('contracts/GrabCoinContract.json', 'r') as f:
            coin_abi = json.load(f)['abi']
        
        coin_address = '0x...'
        contracts['coin'] = self.web3.eth.contract(
            address=coin_address,
            abi=coin_abi
        )
        
        return contracts
    
    def issue_certificate(self, student_id, certificate_data):
        """Issue verifiable certificate on blockchain"""
        # Create certificate metadata
        certificate_id = str(uuid.uuid4())
        metadata = {
            'id': certificate_id,
            'student_id': student_id,
            'issued_by': 'NUST University',
            'issue_date': datetime.utcnow().isoformat(),
            'type': certificate_data['type'],
            'achievement': certificate_data['achievement'],
            'grades': certificate_data.get('grades', {}),
            'skills': certificate_data.get('skills', []),
            'verification_url': f'https://verify.nust.edu/{certificate_id}'
        }
        
        # Calculate hash
        metadata_hash = hashlib.sha256(
            json.dumps(metadata, sort_keys=True).encode()
        ).hexdigest()
        
        # Store metadata on IPFS
        ipfs_hash = self.store_on_ipfs(metadata)
        
        # Issue on blockchain
        tx_hash = self.contracts['certificate'].functions.issueCertificate(
            student_id,
            metadata_hash,
            ipfs_hash,
            int(datetime.utcnow().timestamp())
        ).transact({
            'from': self.account.address,
            'gas': 200000
        })
        
        # Wait for transaction confirmation
        receipt = self.web3.eth.waitForTransactionReceipt(tx_hash)
        
        return {
            'certificate_id': certificate_id,
            'tx_hash': tx_hash.hex(),
            'ipfs_hash': ipfs_hash,
            'metadata': metadata
        }
    
    def verify_certificate(self, certificate_id):
        """Verify certificate authenticity on blockchain"""
        # Get certificate from blockchain
        certificate_data = self.contracts['certificate'].functions.getCertificate(
            certificate_id
        ).call()
        
        if certificate_data[0] == '0x0000000000000000000000000000000000000000':
            return {'valid': False, 'reason': 'Certificate not found'}
        
        # Check if revoked
        is_revoked = self.contracts['certificate'].functions.isRevoked(
            certificate_id
        ).call()
        
        if is_revoked:
            return {'valid': False, 'reason': 'Certificate revoked'}
        
        # Retrieve metadata from IPFS
        metadata = self.retrieve_from_ipfs(certificate_data[2])  # IPFS hash
        
        # Verify hash
        calculated_hash = hashlib.sha256(
            json.dumps(metadata, sort_keys=True).encode()
        ).hexdigest()
        
        if calculated_hash != certificate_data[1]:  # metadata hash
            return {'valid': False, 'reason': 'Hash mismatch'}
        
        return {
            'valid': True,
            'metadata': metadata,
            'issued_by': certificate_data[0],
            'issue_date': certificate_data[3],
            'last_verified': datetime.utcnow().isoformat()
        }
    
    def create_nft_certificate(self, student_id, certificate_data, image_url):
        """Create NFT certificate (ERC-721)"""
        # Mint NFT
        tx_hash = self.contracts['certificate'].functions.mintNFT(
            student_id,
            certificate_data['title'],
            image_url,
            json.dumps(certificate_data)
        ).transact({
            'from': self.account.address,
            'gas': 300000
        })
        
        receipt = self.web3.eth.waitForTransactionReceipt(tx_hash)
        
        # Get token ID from event logs
        event_logs = self.contracts['certificate'].events.NFTMinted().processReceipt(receipt)
        token_id = event_logs[0]['args']['tokenId']
        
        return {
            'token_id': token_id,
            'nft_contract': self.contracts['certificate'].address,
            'tx_hash': tx_hash.hex()
        }
    
    def transfer_coin(self, from_address, to_address, amount, reason=''):
        """Transfer Grab Coins between users"""
        # Convert amount to wei
        amount_wei = self.web3.toWei(amount, 'ether')
        
        tx_hash = self.contracts['coin'].functions.transfer(
            to_address,
            amount_wei
        ).transact({
            'from': from_address,
            'gas': 100000
        })
        
        # Log transaction
        self.log_transaction(
            'coin_transfer',
            from_address,
            to_address,
            amount,
            reason
        )
        
        return tx_hash.hex()
    
    def create_marketplace_listing(self, seller, item_data, price):
        """Create blockchain listing for marketplace item"""
        listing_id = str(uuid.uuid4())
        
        # Store item data on IPFS
        ipfs_hash = self.store_on_ipfs(item_data)
        
        # Create listing on blockchain
        tx_hash = self.contracts['marketplace'].functions.createListing(
            listing_id,
            seller,
            ipfs_hash,
            self.web3.toWei(price, 'ether'),
            int(datetime.utcnow().timestamp())
        ).transact({
            'from': seller,
            'gas': 250000
        })
        
        return {
            'listing_id': listing_id,
            'tx_hash': tx_hash.hex(),
            'ipfs_hash': ipfs_hash
        }
    
    def execute_marketplace_transaction(self, buyer, listing_id, amount):
        """Execute secure marketplace transaction"""
        # Get listing details
        listing = self.contracts['marketplace'].functions.getListing(listing_id).call()
        
        # Escrow payment
        escrow_tx = self.contracts['marketplace'].functions.escrowPayment(
            listing_id,
            self.web3.toWei(amount, 'ether')
        ).transact({
            'from': buyer,
            'value': self.web3.toWei(amount, 'ether'),
            'gas': 200000
        })
        
        # Update listing status
        update_tx = self.contracts['marketplace'].functions.updateListingStatus(
            listing_id,
            'paid'
        ).transact({
            'from': self.account.address,
            'gas': 100000
        })
        
        return {
            'escrow_tx': escrow_tx.hex(),
            'update_tx': update_tx.hex()
        }
    
    def release_escrow(self, listing_id, seller, buyer_approved=True):
        """Release escrowed funds after delivery confirmation"""
        if buyer_approved:
            # Release to seller
            tx_hash = self.contracts['marketplace'].functions.releasePayment(
                listing_id,
                seller
            ).transact({
                'from': self.account.address,
                'gas': 150000
            })
        else:
            # Refund to buyer (dispute resolution)
            tx_hash = self.contracts['marketplace'].functions.refundPayment(
                listing_id
            ).transact({
                'from': self.account.address,
                'gas': 150000
            })
        
        return tx_hash.hex()
    
    def store_on_ipfs(self, data):
        """Store data on IPFS"""
        with ipfshttpclient.connect() as client:
            # Convert data to JSON string
            if isinstance(data, dict):
                data_str = json.dumps(data, sort_keys=True)
            else:
                data_str = str(data)
            
            # Add to IPFS
            result = client.add_str(data_str)
            
            return result
    
    def retrieve_from_ipfs(self, ipfs_hash):
        """Retrieve data from IPFS"""
        with ipfshttpclient.connect() as client:
            data_str = client.cat(ipfs_hash)
            
            try:
                return json.loads(data_str)
            except json.JSONDecodeError:
                return data_str.decode()
    
    def log_transaction(self, tx_type, from_addr, to_addr, amount, metadata=''):
        """Log transaction to blockchain"""
        tx_data = {
            'type': tx_type,
            'from': from_addr,
            'to': to_addr,
            'amount': amount,
            'metadata': metadata,
            'timestamp': datetime.utcnow().isoformat()
        }
        
        # Store on IPFS
        ipfs_hash = self.store_on_ipfs(tx_data)
        
        # Log to blockchain
        self.contracts['marketplace'].functions.logTransaction(
            tx_type,
            from_addr,
            to_addr,
            self.web3.toWei(amount, 'ether'),
            ipfs_hash
        ).transact({
            'from': self.account.address,
            'gas': 100000
        })
    
    def create_smart_contract_gradebook(self, course_id, students):
        """Create smart contract for immutable gradebook"""
        # Deploy new gradebook contract
        with open('contracts/GradebookContract.json', 'r') as f:
            gradebook_data = json.load(f)
        
        # Deploy contract
        Gradebook = self.web3.eth.contract(
            abi=gradebook_data['abi'],
            bytecode=gradebook_data['bytecode']
        )
        
        tx_hash = Gradebook.constructor(
            course_id,
            self.account.address,  # Instructor
            students
        ).transact({
            'from': self.account.address,
            'gas': 2000000
        })
        
        receipt = self.web3.eth.waitForTransactionReceipt(tx_hash)
        
        # Get contract address
        contract_address = receipt.contractAddress
        
        return {
            'contract_address': contract_address,
            'tx_hash': tx_hash.hex()
        }
    
    def record_grade(self, gradebook_address, student_id, assignment, grade, proof=''):
        """Record grade on blockchain gradebook"""
        # Load contract
        with open('contracts/GradebookContract.json', 'r') as f:
            abi = json.load(f)['abi']
        
        gradebook = self.web3.eth.contract(address=gradebook_address, abi=abi)
        
        # Record grade
        tx_hash = gradebook.functions.recordGrade(
            student_id,
            assignment,
            grade,
            proof
        ).transact({
            'from': self.account.address,
            'gas': 150000
        })
        
        return tx_hash.hex()

class VerifiableCredentials:
    def __init__(self):
        self.did_registry = {}
        
    def create_did(self, entity_type, entity_id):
        """Create Decentralized Identifier for entity"""
        did = f"did:nust:{entity_type}:{entity_id}"
        
        # Generate key pair
        account = Account.create()
        
        # Register DID
        self.did_registry[did] = {
            'public_key': account.address,
            'private_key': account.key.hex(),
            'created': datetime.utcnow().isoformat()
        }
        
        return {
            'did': did,
            'public_key': account.address
        }
    
    def issue_verifiable_credential(self, issuer_did, holder_did, claim, expiration=None):
        """Issue W3C Verifiable Credential"""
        credential = {
            "@context": [
                "https://www.w3.org/2018/credentials/v1",
                "https://www.w3.org/2018/credentials/examples/v1"
            ],
            "id": f"urn:uuid:{uuid.uuid4()}",
            "type": ["VerifiableCredential", "NUSTAcademicCredential"],
            "issuer": issuer_did,
            "issuanceDate": datetime.utcnow().isoformat(),
            "expirationDate": expiration,
            "credentialSubject": {
                "id": holder_did,
                **claim
            }
        }
        
        # Create proof (signature)
        credential = self.sign_credential(credential, issuer_did)
        
        return credential
    
    def sign_credential(self, credential, issuer_did):
        """Sign credential with issuer's private key"""
        private_key = self.did_registry[issuer_did]['private_key']
        
        # Create signing data
        to_sign = json.dumps(credential, sort_keys=True)
        
        # Sign
        signed_message = Account.sign_message(to_sign, private_key)
        
        # Add proof
        credential['proof'] = {
            "type": "EcdsaSecp256k1Signature2019",
            "created": datetime.utcnow().isoformat(),
            "verificationMethod": f"{issuer_did}#keys-1",
            "proofPurpose": "assertionMethod",
            "jws": signed_message.signature.hex()
        }
        
        return credential
    
    def verify_credential(self, credential):
        """Verify credential signature"""
        # Extract proof
        proof = credential.pop('proof', None)
        if not proof:
            return False
        
        # Get issuer's public key
        issuer_did = credential['issuer']
        public_key = self.did_registry.get(issuer_did, {}).get('public_key')
        if not public_key:
            return False
        
        # Verify signature
        to_verify = json.dumps(credential, sort_keys=True)
        
        try:
            recovered_address = Account.recover_message(
                to_verify,
                signature=proof['jws']
            )
            return recovered_address.lower() == public_key.lower()
        except:
            return False

# Usage example
if __name__ == "__main__":
    # Initialize blockchain
    blockchain = NUSTBlockchain(network='testnet')
    
    # Issue a certificate
    certificate = blockchain.issue_certificate(
        student_id='CS2023001',
        certificate_data={
            'type': 'Course_Completion',
            'achievement': 'Advanced Machine Learning',
            'grades': {'final_exam': 'A', 'project': 'A+'},
            'skills': ['TensorFlow', 'PyTorch', 'NLP']
        }
    )
    
    print(f"Certificate issued: {certificate['certificate_id']}")
    print(f"Transaction: {certificate['tx_hash']}")
    print(f"IPFS: {certificate['ipfs_hash']}")
    
    # Verify certificate
    verification = blockchain.verify_certificate(certificate['certificate_id'])
    print(f"Verification result: {verification['valid']}")