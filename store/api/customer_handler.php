<?php
// /cloudrx/store_admin/api/customer_handler.php

// It's crucial that no whitespace or characters are output before this line.

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/database.php'; // Adjust path to your database config

// --- Security Check ---
if (!isset($_SESSION['store_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Access Denied']);
    exit();
}

// Set the content type to JSON for all responses
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$store_id = $_SESSION['store_id'];

switch ($action) {
    // --- ACTION: Search for customers/patients ---
    case 'search':
        $term = trim($_GET['term'] ?? '');
        if (empty($term)) {
            echo json_encode([]);
            exit();
        }
        
        $results = [];
        $like_term = '%' . $term . '%';

        // 1. Search local 'customers' table (for Walking and previously saved patients)
        $stmt_local = $pdo->prepare("
            SELECT id, name, mrn, customer_type 
            FROM customers 
            WHERE store_id = ? AND (name LIKE ? OR mrn LIKE ?)
            LIMIT 10
        ");
        $stmt_local->execute([$store_id, $like_term, $like_term]);
        $local_customers = $stmt_local->fetchAll(PDO::FETCH_ASSOC);

        foreach ($local_customers as $customer) {
            $results[] = [
                'id' => $customer['id'],
                'label' => $customer['name'] . ($customer['mrn'] ? ' (' . $customer['mrn'] . ')' : ' - Walking'),
                'value' => $customer['name'],
                'type' => 'LOCAL' // Differentiate local results
            ];
        }

        // 2. TODO: Search external "CIV" API for OPD patients
        // You will need to implement this part based on your API's documentation.
        // $civ_results = function_to_call_civ_api($term);
        // foreach ($civ_results as $patient) {
        //     $results[] = [
        //         'id' => $patient['mrn'], // Use MRN as the unique ID for API results
        //         'label' => $patient['name'] . ' (' . $patient['mrn'] . ') - OPD Patient',
        //         'value' => $patient['name'],
        //         'type' => 'API' // Differentiate API results
        //     ];
        // }
        
        echo json_encode($results);
        break;

    // --- ACTION: Get full details for a specific OPD patient from API ---
    case 'get_opd_details':
        $mrn = $_GET['mrn'] ?? '';
        if (empty($mrn)) {
            http_response_code(400);
            echo json_encode(['error' => 'MRN is required.']);
            exit();
        }

        // TODO: Call the external "CIV" API with the MRN to get full patient data
        // $patient_details = function_to_get_patient_by_mrn($mrn);
        
        // For demonstration, here is some dummy data:
        $patient_details = [
            'name' => 'John Doe (from API)',
            'mrn' => $mrn,
            'age' => 45,
            'sex' => 'Male',
            'phone' => '9876543210',
            'address' => '123 API Street, API City'
        ];
        
        echo json_encode($patient_details);
        break;
        
    // --- ACTION: Create a new walking customer before saving a sale ---
    case 'create_walking_customer':
        // This action uses POST since it creates data
        $name = $_POST['name'] ?? 'Walking Customer';
        $phone = $_POST['phone'] ?? null;
        $age = $_POST['age'] ?? null;
        $sex = $_POST['sex'] ?? null;
        
        try {
            $stmt = $pdo->prepare("
                INSERT INTO customers (store_id, customer_type, name, phone, age, sex) 
                VALUES (?, 'WALKING', ?, ?, ?, ?)
            ");
            $stmt->execute([$store_id, $name, $phone, $age, $sex]);
            $customer_id = $pdo->lastInsertId();
            echo json_encode(['success' => true, 'customer_id' => $customer_id]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action.']);
        break;
}

?>