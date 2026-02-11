<?php
// Test script for getCoordinates function
require_once 'delivery.php';

// Test cases
$testAddresses = [
    'National University of Science and Technology, Harare, Zimbabwe',
    'Invalid Address That Should Fail',
    '123 Main Street, Anytown, USA'
];

echo "Testing getCoordinates function:\n\n";

foreach ($testAddresses as $address) {
    echo "Testing address: $address\n";
    $coords = getCoordinates($address);
    echo "  Latitude: " . $coords['lat'] . "\n";
    echo "  Longitude: " . $coords['lng'] . "\n";
    echo "  (Note: With placeholder API key, this will return default NUST coordinates)\n\n";
}

echo "Test completed.\n";
?>
