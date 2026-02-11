// mobile-app.js - React Native/Flutter hybrid mobile app
import React, { useState, useEffect } from 'react';
import {
  View,
  Text,
  StyleSheet,
  FlatList,
  TouchableOpacity,
  Image,
  Alert,
  ActivityIndicator,
  Platform,
} from 'react-native';
import { NavigationContainer } from '@react-navigation/native';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { createStackNavigator } from '@react-navigation/stack';
import Icon from 'react-native-vector-icons/Ionicons';
import MapView, { Marker, PROVIDER_GOOGLE } from 'react-native-maps';
import { Camera } from 'react-native-camera-kit';
import { BleManager } from 'react-native-ble-plx';
import PushNotification from 'react-native-push-notification';
import { Accelerometer, Gyroscope } from 'react-native-sensors';
import { Buffer } from 'buffer';

// Main App Component
const NUSTConnectApp = () => {
  const Tab = createBottomTabNavigator();
  const Stack = createStackNavigator();
  
  return (
    <NavigationContainer>
      <Tab.Navigator
        screenOptions={({ route }) => ({
          tabBarIcon: ({ focused, color, size }) => {
            let iconName;
            switch (route.name) {
              case 'Home':
                iconName = focused ? 'home' : 'home-outline';
                break;
              case 'Marketplace':
                iconName = focused ? 'cart' : 'cart-outline';
                break;
              case 'Chat':
                iconName = focused ? 'chatbubbles' : 'chatbubbles-outline';
                break;
              case 'Print':
                iconName = focused ? 'print' : 'print-outline';
                break;
              case 'Profile':
                iconName = focused ? 'person' : 'person-outline';
                break;
            }
            return <Icon name={iconName} size={size} color={color} />;
          },
        })}
        tabBarOptions={{
          activeTintColor: '#0056b3',
          inactiveTintColor: 'gray',
        }}
      >
        <Tab.Screen name="Home" component={HomeScreen} />
        <Tab.Screen name="Marketplace" component={MarketplaceStack} />
        <Tab.Screen name="Chat" component={ChatScreen} />
        <Tab.Screen name="Print" component={PrintScreen} />
        <Tab.Screen name="Profile" component={ProfileStack} />
      </Tab.Navigator>
    </NavigationContainer>
  );
};

// Home Screen with AI Assistant
const HomeScreen = () => {
  const [userData, setUserData] = useState(null);
  const [notifications, setNotifications] = useState([]);
  const [aiResponse, setAiResponse] = useState('');
  const [isListening, setIsListening] = useState(false);
  
  useEffect(() => {
    fetchUserData();
    setupPushNotifications();
    startVoiceAssistant();
  }, []);
  
  const fetchUserData = async () => {
    try {
      const response = await fetch(`${API_URL}/api/user/profile`, {
        headers: { 'Authorization': `Bearer ${await getAuthToken()}` }
      });
      const data = await response.json();
      setUserData(data);
    } catch (error) {
      console.error('Error fetching user data:', error);
    }
  };
  
  const setupPushNotifications = () => {
    PushNotification.configure({
      onRegister: (token) => {
        registerDeviceToken(token.token);
      },
      onNotification: (notification) => {
        handleNotification(notification);
      },
      permissions: {
        alert: true,
        badge: true,
        sound: true,
      },
      popInitialNotification: true,
      requestPermissions: Platform.OS === 'ios',
    });
  };
  
  const startVoiceAssistant = () => {
    // Initialize voice recognition
    if (Platform.OS === 'ios') {
      // Use SiriKit or speech recognition
    } else {
      // Use Android SpeechRecognizer
    }
  };
  
  const askAI = async (question) => {
    try {
      const response = await fetch(`${API_URL}/api/ai/assistant`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': `Bearer ${await getAuthToken()}`
        },
        body: JSON.stringify({ question })
      });
      const data = await response.json();
      setAiResponse(data.response);
      speakResponse(data.response);
    } catch (error) {
      console.error('Error asking AI:', error);
    }
  };
  
  const speakResponse = (text) => {
    // Text-to-speech implementation
    if (Platform.OS === 'ios') {
      // Use AVSpeechSynthesizer
    } else {
      // Use TextToSpeech
    }
  };
  
  return (
    <View style={styles.container}>
      <View style={styles.header}>
        <Text style={styles.welcomeText}>
          Welcome back, {userData?.full_name || 'Student'}!
        </Text>
        <View style={styles.coinDisplay}>
          <Icon name="logo-bitcoin" size={20} color="#FFD700" />
          <Text style={styles.coinText}>{userData?.coins || 0} Coins</Text>
        </View>
      </View>
      
      <View style={styles.quickActions}>
        <TouchableOpacity style={styles.actionButton}>
          <Icon name="qr-code" size={30} color="#0056b3" />
          <Text style={styles.actionText}>Scan & Pay</Text>
        </TouchableOpacity>
        <TouchableOpacity style={styles.actionButton}>
          <Icon name="bus" size={30} color="#0056b3" />
          <Text style={styles.actionText}>Campus Shuttle</Text>
        </TouchableOpacity>
        <TouchableOpacity style={styles.actionButton}>
          <Icon name="calendar" size={30} color="#0056b3" />
          <Text style={styles.actionText}>Events</Text>
        </TouchableOpacity>
      </View>
      
      <View style={styles.aiAssistant}>
        <Text style={styles.aiTitle}>AI Assistant</Text>
        <TouchableOpacity 
          style={styles.aiButton}
          onPress={() => askAI('What can you help me with?')}
        >
          <Icon name="mic" size={24} color="white" />
          <Text style={styles.aiButtonText}>Ask AI</Text>
        </TouchableOpacity>
        {aiResponse ? (
          <View style={styles.aiResponse}>
            <Text style={styles.aiResponseText}>{aiResponse}</Text>
          </View>
        ) : null}
      </View>
      
      <View style={styles.notifications}>
        <Text style={styles.sectionTitle}>Notifications</Text>
        <FlatList
          data={notifications}
          renderItem={({ item }) => (
            <View style={styles.notificationItem}>
              <Icon name={getNotificationIcon(item.type)} size={20} color="#0056b3" />
              <View style={styles.notificationContent}>
                <Text style={styles.notificationTitle}>{item.title}</Text>
                <Text style={styles.notificationMessage}>{item.message}</Text>
                <Text style={styles.notificationTime}>{formatTime(item.timestamp)}</Text>
              </View>
            </View>
          )}
          keyExtractor={item => item.id}
        />
      </View>
    </View>
  );
};

// AR Campus Navigation
const ARNavigationScreen = () => {
  const [location, setLocation] = useState(null);
  const [destination, setDestination] = useState(null);
  const [arObjects, setArObjects] = useState([]);
  
  useEffect(() => {
    startLocationTracking();
    loadARMarkers();
  }, []);
  
  const startLocationTracking = () => {
    // Use GPS and indoor positioning (BLE beacons)
    const bleManager = new BleManager();
    
    bleManager.startDeviceScan(null, null, (error, device) => {
      if (device) {
        // Process BLE beacon data for indoor positioning
        updateIndoorPosition(device);
      }
    });
    
    // Also use device sensors for better accuracy
    const accelerometer = new Accelerometer({ updateInterval: 100 });
    const gyroscope = new Gyroscope({ updateInterval: 100 });
    
    accelerometer.subscribe(({ x, y, z }) => {
      // Use sensor fusion for step counting and orientation
    });
    
    gyroscope.subscribe(({ x, y, z }) => {
      // Update device orientation
    });
  };
  
  const loadARMarkers = () => {
    // Load AR markers for campus locations
    const markers = [
      {
        id: 1,
        name: 'Library',
        type: 'building',
        coordinates: { latitude: -17.8249, longitude: 31.0530 },
        arModel: 'library.glb',
        info: 'Open 24/7, printing services available'
      },
      {
        id: 2,
        name: 'Cafeteria',
        type: 'food',
        coordinates: { latitude: -17.8251, longitude: 31.0532 },
        arModel: 'cafeteria.glb',
        info: 'Meal plans accepted, vegetarian options available'
      },
      // Add more markers
    ];
    
    setArObjects(markers);
  };
  
  const navigateTo = (destinationName) => {
    // Calculate route and display AR directions
    const route = calculateRoute(location, destinationName);
    displayARPath(route);
  };
  
  return (
    <View style={styles.arContainer}>
      <Camera
        style={styles.cameraView}
        cameraOptions={{
          flashMode: 'auto',
          focusMode: 'on',
          zoomMode: 'on',
        }}
        scanBarcode={true}
        onReadCode={(event) => {
          // Handle QR codes for location markers
          handleQRCode(event.nativeEvent.codeStringValue);
        }}
      />
      
      <View style={styles.arOverlay}>
        {arObjects.map(marker => (
          <View 
            key={marker.id}
            style={[
              styles.arMarker,
              { 
                top: calculateMarkerPosition(marker.coordinates).y,
                left: calculateMarkerPosition(marker.coordinates).x
              }
            ]}
          >
            <Text style={styles.arMarkerText}>{marker.name}</Text>
          </View>
        ))}
      </View>
      
      <View style={styles.arControls}>
        <TouchableOpacity style={styles.controlButton}>
          <Icon name="locate" size={24} color="white" />
        </TouchableOpacity>
        <TouchableOpacity style={styles.controlButton}>
          <Icon name="compass" size={24} color="white" />
        </TouchableOpacity>
        <TouchableOpacity style={styles.controlButton}>
          <Icon name="layers" size={24} color="white" />
        </TouchableOpacity>
      </View>
    </View>
  );
};

// Smart Printing with NFC
const SmartPrintScreen = () => {
  const [printJobs, setPrintJobs] = useState([]);
  const [selectedPrinter, setSelectedPrinter] = useState(null);
  const [nfcEnabled, setNfcEnabled] = useState(false);
  
  useEffect(() => {
    checkNFC();
    discoverPrinters();
  }, []);
  
  const checkNFC = () => {
    // Check if device supports NFC
    if (Platform.OS === 'android') {
      NfcManager.isSupported().then(supported => {
        setNfcEnabled(supported);
        if (supported) {
          NfcManager.start();
        }
      });
    }
  };
  
  const discoverPrinters = () => {
    // Discover nearby printers via Bluetooth and WiFi
    const bleManager = new BleManager();
    
    bleManager.startDeviceScan(null, null, (error, device) => {
      if (device && device.name?.includes('Printer')) {
        // Found a printer
        connectToPrinter(device);
      }
    });
    
    // Also scan WiFi for network printers
    scanWiFiPrinters();
  };
  
  const tapToPrint = async () => {
    // NFC tap to print
    try {
      await NfcManager.registerTagEvent();
      
      // Wait for NFC tag
      NfcManager.setEventListener(NfcEvents.DiscoverTag, (tag) => {
        // Read printer ID from NFC tag
        const printerId = decodeNfcTag(tag);
        selectPrinter(printerId);
        
        // Send print job
        sendPrintJob(selectedPrinter);
      });
    } catch (error) {
      console.error('NFC error:', error);
    }
  };
  
  const uploadFile = async (file) => {
    // Upload file to cloud and prepare for printing
    const formData = new FormData();
    formData.append('file', file);
    
    const response = await fetch(`${API_URL}/api/print/upload`, {
      method: 'POST',
      headers: {
        'Authorization': `Bearer ${await getAuthToken()}`,
        'Content-Type': 'multipart/form-data',
      },
      body: formData,
    });
    
    const data = await response.json();
    setPrintJobs([...printJobs, data.job]);
  };
  
  const calculatePrintCost = (pages, color, duplex) => {
    // AI-powered cost optimization
    const aiResponse = await fetch(`${API_URL}/api/ai/print-optimize`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        pages,
        color,
        duplex,
        document_type: 'academic'
      })
    });
    
    const optimization = await aiResponse.json();
    return optimization.suggested_cost;
  };
  
  return (
    <View style={styles.printContainer}>
      <Text style={styles.sectionTitle}>Smart Printing</Text>
      
      <View style={styles.printMethods}>
        <TouchableOpacity style={styles.methodButton} onPress={tapToPrint}>
          <Icon name="phone-portrait" size={40} color="#0056b3" />
          <Text style={styles.methodText}>Tap & Print</Text>
          <Text style={styles.methodSubtext}>Use NFC</Text>
        </TouchableOpacity>
        
        <TouchableOpacity style={styles.methodButton} onPress={() => openFilePicker()}>
          <Icon name="cloud-upload" size={40} color="#0056b3" />
          <Text style={styles.methodText}>Upload File</Text>
          <Text style={styles.methodSubtext}>From device</Text>
        </TouchableOpacity>
      </View>
      
      <View style={styles.printerList}>
        <Text style={styles.subtitle}>Available Printers</Text>
        <FlatList
          data={printers}
          renderItem={({ item }) => (
            <TouchableOpacity 
              style={[
                styles.printerItem,
                selectedPrinter?.id === item.id && styles.selectedPrinter
              ]}
              onPress={() => setSelectedPrinter(item)}
            >
              <Icon name="print" size={24} color="#0056b3" />
              <View style={styles.printerInfo}>
                <Text style={styles.printerName}>{item.name}</Text>
                <Text style={styles.printerDetails}>
                  {item.location} • {item.distance}m • {item.status}
                </Text>
              </View>
              <View style={styles.printerStats}>
                <Text style={styles.printerQueue}>{item.queue} in queue</Text>
                <Text style={styles.printerCost}>${item.cost_per_page}/page</Text>
              </View>
            </TouchableOpacity>
          )}
        />
      </View>
      
      <View style={styles.printPreview}>
        <Text style={styles.subtitle}>Print Preview</Text>
        {/* Document preview component */}
      </View>
      
      <TouchableOpacity style={styles.printButton} disabled={!selectedPrinter}>
        <Text style={styles.printButtonText}>
          Print Now ({calculatePrintCost()} coins)
        </Text>
      </TouchableOpacity>
    </View>
  );
};

// Marketplace with AR Product View
const MarketplaceARView = () => {
  const [products, setProducts] = useState([]);
  const [arProduct, setArProduct] = useState(null);
  const [cart, setCart] = useState([]);
  
  const viewInAR = async (product) => {
    // Load 3D model for AR viewing
    const model = await load3DModel(product.model_url);
    setArProduct({ ...product, model });
  };
  
  const tryOnClothing = async (clothingItem) => {
    // Use body tracking to try on clothing virtually
    const bodyMeasurements = await scanBody();
    const fittedModel = await fitClothing(clothingItem.model, bodyMeasurements);
    setArProduct({ ...clothingItem, model: fittedModel });
  };
  
  const scanQRForProduct = () => {
    // Scan QR code on physical product to view details
    CameraKit.showScanner((result) => {
      fetchProductByQR(result.code);
    });
  };
  
  return (
    <View style={styles.marketplaceContainer}>
      {arProduct ? (
        <View style={styles.arViewer}>
          <ARView
            model={arProduct.model}
            style={styles.arScene}
            onTap={(position) => {
              // Handle interactions with AR object
              showProductDetails(arProduct);
            }}
          />
          <View style={styles.arControls}>
            <TouchableOpacity 
              style={styles.arControlButton}
              onPress={() => setArProduct(null)}
            >
              <Icon name="close" size={24} color="white" />
            </TouchableOpacity>
            <TouchableOpacity style={styles.arControlButton}>
              <Icon name="cart" size={24} color="white" />
            </TouchableOpacity>
            <TouchableOpacity style={styles.arControlButton}>
              <Icon name="share" size={24} color="white" />
            </TouchableOpacity>
          </View>
        </View>
      ) : (
        <>
          <View style={styles.scanSection}>
            <TouchableOpacity 
              style={styles.scanButton}
              onPress={scanQRForProduct}
            >
              <Icon name="qr-code" size={30} color="white" />
              <Text style={styles.scanButtonText}>Scan Product QR</Text>
            </TouchableOpacity>
          </View>
          
          <FlatList
            data={products}
            numColumns={2}
            renderItem={({ item }) => (
              <TouchableOpacity 
                style={styles.productCard}
                onPress={() => viewInAR(item)}
              >
                <Image source={{ uri: item.image }} style={styles.productImage} />
                <Text style={styles.productName}>{item.name}</Text>
                <Text style={styles.productPrice}>${item.price}</Text>
                {item.ar_supported && (
                  <View style={styles.arBadge}>
                    <Text style={styles.arBadgeText}>AR View</Text>
                  </View>
                )}
              </TouchableOpacity>
            )}
            keyExtractor={item => item.id}
          />
        </>
      )}
    </View>
  );
};

// Blockchain Certificates
const BlockchainCertificateScreen = () => {
  const [certificates, setCertificates] = useState([]);
  const [walletAddress, setWalletAddress] = useState('');
  
  useEffect(() => {
    loadCertificates();
    setupBlockchainWallet();
  }, []);
  
  const setupBlockchainWallet = async () => {
    // Initialize blockchain wallet (Ethereum-based)
    const wallet = await createBlockchainWallet();
    setWalletAddress(wallet.address);
    
    // Connect to NUST blockchain network
    const provider = new ethers.providers.JsonRpcProvider(BLOCKCHAIN_RPC);
    const signer = new ethers.Wallet(wallet.privateKey, provider);
    
    // Load NUST Certificate Smart Contract
    const contract = new ethers.Contract(
      CERTIFICATE_CONTRACT_ADDRESS,
      CERTIFICATE_ABI,
      signer
    );
  };
  
  const issueCertificate = async (studentId, achievement, metadata) => {
    // Issue certificate on blockchain
    const tx = await contract.issueCertificate(
      studentId,
      achievement,
      metadata,
      { gasLimit: 1000000 }
    );
    
    await tx.wait();
    
    // Generate verifiable credential
    const vc = await createVerifiableCredential({
      id: `urn:uuid:${uuidv4()}`,
      issuer: 'did:nust:edu',
      issuanceDate: new Date().toISOString(),
      credentialSubject: {
        id: `did:student:${studentId}`,
        achievement,
        metadata
      }
    });
    
    // Store IPFS hash on blockchain
    const ipfsHash = await uploadToIPFS(vc);
    await contract.storeIPFSHash(studentId, ipfsHash);
  };
  
  const verifyCertificate = async (certificateId) => {
    // Verify certificate on blockchain
    const isValid = await contract.verifyCertificate(certificateId);
    
    if (isValid) {
      // Get certificate details
      const cert = await contract.getCertificate(certificateId);
      
      // Check revocation status
      const isRevoked = await contract.isRevoked(certificateId);
      
      return { valid: !isRevoked, certificate: cert };
    }
    
    return { valid: false };
  };
  
  const shareCertificate = async (certificateId, recipientEmail) => {
    // Create shareable link with encryption
    const encrypted = await encryptCertificate(certificateId, recipientEmail);
    const shareToken = generateShareToken(encrypted);
    
    return `${SHARE_BASE_URL}/certificate/${shareToken}`;
  };
  
  return (
    <View style={styles.certificateContainer}>
      <Text style={styles.sectionTitle}>Blockchain Certificates</Text>
      <Text style={styles.walletAddress}>
        Wallet: {shortenAddress(walletAddress)}
      </Text>
      
      <View style={styles.certificateList}>
        {certificates.map(cert => (
          <TouchableOpacity 
            key={cert.id}
            style={styles.certificateCard}
            onPress={() => verifyCertificate(cert.id)}
          >
            <View style={styles.certificateHeader}>
              <Icon name="shield-checkmark" size={24} color="#28a745" />
              <Text style={styles.certificateTitle}>{cert.achievement}</Text>
            </View>
            <Text style={styles.certificateDate}>
              Issued: {formatDate(cert.issueDate)}
            </Text>
            <Text style={styles.certificateId}>
              ID: {cert.id.substring(0, 16)}...
            </Text>
            <View style={styles.certificateActions}>
              <TouchableOpacity style={styles.certActionButton}>
                <Icon name="share" size={20} color="#0056b3" />
                <Text style={styles.certActionText}>Share</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.certActionButton}>
                <Icon name="download" size={20} color="#0056b3" />
                <Text style={styles.certActionText}>Download</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.certActionButton}>
                <Icon name="qr-code" size={20} color="#0056b3" />
                <Text style={styles.certActionText}>QR Code</Text>
              </TouchableOpacity>
            </View>
          </TouchableOpacity>
        ))}
      </View>
      
      <TouchableOpacity style={styles.issueButton}>
        <Text style={styles.issueButtonText}>Issue New Certificate</Text>
      </TouchableOpacity>
    </View>
  );
};

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#f5f7fa',
  },
  header: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    padding: 20,
    backgroundColor: 'white',
    elevation: 3,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.1,
    shadowRadius: 4,
  },
  welcomeText: {
    fontSize: 18,
    fontWeight: 'bold',
    color: '#333',
  },
  coinDisplay: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: '#FFF9E6',
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: 20,
  },
  coinText: {
    marginLeft: 5,
    fontWeight: '600',
    color: '#B8860B',
  },
  quickActions: {
    flexDirection: 'row',
    justifyContent: 'space-around',
    padding: 20,
    backgroundColor: 'white',
    marginTop: 10,
  },
  actionButton: {
    alignItems: 'center',
    padding: 10,
  },
  actionText: {
    marginTop: 5,
    fontSize: 12,
    color: '#666',
  },
  aiAssistant: {
    backgroundColor: 'white',
    margin: 15,
    padding: 20,
    borderRadius: 10,
    elevation: 2,
  },
  aiTitle: {
    fontSize: 16,
    fontWeight: 'bold',
    marginBottom: 15,
    color: '#333',
  },
  aiButton: {
    flexDirection: 'row',
    backgroundColor: '#0056b3',
    padding: 15,
    borderRadius: 25,
    alignItems: 'center',
    justifyContent: 'center',
  },
  aiButtonText: {
    color: 'white',
    marginLeft: 10,
    fontWeight: '600',
    fontSize: 16,
  },
  aiResponse: {
    marginTop: 15,
    padding: 15,
    backgroundColor: '#f0f8ff',
    borderRadius: 8,
  },
  aiResponseText: {
    color: '#333',
    fontSize: 14,
  },
  // Add more styles...
});

export default NUSTConnectApp;