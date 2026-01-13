<?php
// api/index.php - Main API endpoint

require_once '../includes/config.php';

header('Content-Type: application/json');

// Enable CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Get request method and path
$method = $_SERVER['REQUEST_METHOD'];
$path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$path_parts = explode('/', $path);
$endpoint = $path_parts[1] ?? '';

// Get API key from header
$api_key = $_SERVER['HTTP_X_API_KEY'] ?? $_GET['api_key'] ?? '';

// Validate API key
$user = validateAPIKey($api_key);
if (!$user && $endpoint != 'auth') {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid API key']);
    exit();
}

// Route requests
switch($endpoint) {
    case 'auth':
        handleAuth($method);
        break;
    case 'requests':
        handleRequests($method, $path_parts, $user);
        break;
    case 'users':
        handleUsers($method, $path_parts, $user);
        break;
    case 'documents':
        handleDocuments($method, $path_parts);
        break;
    case 'statistics':
        handleStatistics($method, $user);
        break;
    default:
        http_response_code(404);
        echo json_encode(['error' => 'Endpoint not found']);
}

function handleAuth($method) {
    if ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['email']) || !isset($data['password'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Email and password required']);
            return;
        }
        
        $email = sanitizeInput($data['email']);
        $password = $data['password'];
        
        $stmt = $GLOBALS['pdo']->prepare("
            SELECT id, email, password, role, api_key 
            FROM users 
            WHERE email = ? AND is_active = 1
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            if (empty($user['api_key'])) {
                // Generate new API key
                $api_key = bin2hex(random_bytes(32));
                $stmt = $GLOBALS['pdo']->prepare("UPDATE users SET api_key = ? WHERE id = ?");
                $stmt->execute([$api_key, $user['id']]);
                $user['api_key'] = $api_key;
            }
            
            // Update last login
            $stmt = $GLOBALS['pdo']->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $stmt->execute([$user['id']]);
            
            // Log security event
            logSecurityEvent($user['id'], 'api_login', 'API authentication successful', 'low');
            
            echo json_encode([
                'success' => true,
                'api_key' => $user['api_key'],
                'user' => [
                    'id' => $user['id'],
                    'email' => $user['email'],
                    'role' => $user['role']
                ]
            ]);
        } else {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid credentials']);
        }
    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
    }
}

function handleRequests($method, $path_parts, $user) {
    $request_id = $path_parts[2] ?? null;
    
    switch($method) {
        case 'GET':
            if ($request_id) {
                getRequest($request_id, $user);
            } else {
                listRequests($user);
            }
            break;
        case 'POST':
            createRequest($user);
            break;
        case 'PUT':
            if ($request_id) {
                updateRequest($request_id, $user);
            }
            break;
        case 'DELETE':
            if ($request_id) {
                deleteRequest($request_id, $user);
            }
            break;
        default:
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
    }
}

function getRequest($request_id, $user) {
    $stmt = $GLOBALS['pdo']->prepare("
        SELECT 
            dr.*,
            u.full_name,
            u.student_id,
            d.name as document_name,
            d.fee as unit_price,
            (SELECT status FROM request_status_logs 
             WHERE request_id = dr.id 
             ORDER BY created_at DESC LIMIT 1) as latest_status
        FROM document_requests dr
        JOIN users u ON dr.student_id = u.id
        JOIN documents d ON dr.document_id = d.id
        WHERE dr.id = ? 
        AND (dr.student_id = ? OR ? = 'admin')
    ");
    $stmt->execute([$request_id, $user['id'], $user['role']]);
    $request = $stmt->fetch();
    
    if ($request) {
        // Get status logs
        $stmt = $GLOBALS['pdo']->prepare("
            SELECT * FROM request_status_logs 
            WHERE request_id = ? 
            ORDER BY created_at ASC
        ");
        $stmt->execute([$request_id]);
        $logs = $stmt->fetchAll();
        
        $request['logs'] = $logs;
        
        echo json_encode($request);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Request not found']);
    }
}

function listRequests($user) {
    $page = $_GET['page'] ?? 1;
    $limit = $_GET['limit'] ?? 20;
    $status = $_GET['status'] ?? '';
    $offset = ($page - 1) * $limit;
    
    $sql = "
        SELECT 
            dr.*,
            u.full_name,
            u.student_id,
            d.name as document_name
        FROM document_requests dr
        JOIN users u ON dr.student_id = u.id
        JOIN documents d ON dr.document_id = d.id
        WHERE 1=1
    ";
    
    $params = [];
    
    if ($user['role'] != 'admin') {
        $sql .= " AND dr.student_id = ?";
        $params[] = $user['id'];
    }
    
    if ($status) {
        $sql .= " AND dr.status = ?";
        $params[] = $status;
    }
    
    $sql .= " ORDER BY dr.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    
    $stmt = $GLOBALS['pdo']->prepare($sql);
    $stmt->execute($params);
    $requests = $stmt->fetchAll();
    
    // Get total count
    $count_sql = "SELECT COUNT(*) as total FROM document_requests WHERE 1=1";
    $count_params = [];
    
    if ($user['role'] != 'admin') {
        $count_sql .= " AND student_id = ?";
        $count_params[] = $user['id'];
    }
    
    if ($status) {
        $count_sql .= " AND status = ?";
        $count_params[] = $status;
    }
    
    $stmt = $GLOBALS['pdo']->prepare($count_sql);
    $stmt->execute($count_params);
    $total = $stmt->fetch()['total'];
    
    echo json_encode([
        'data' => $requests,
        'pagination' => [
            'page' => (int)$page,
            'limit' => (int)$limit,
            'total' => (int)$total,
            'pages' => ceil($total / $limit)
        ]
    ]);
}

function createRequest($user) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $required = ['document_id', 'purpose'];
    foreach ($required as $field) {
        if (!isset($data[$field]) || empty($data[$field])) {
            http_response_code(400);
            echo json_encode(['error' => "Missing required field: $field"]);
            return;
        }
    }
    
    try {
        $GLOBALS['pdo']->beginTransaction();
        
        // Get document details
        $stmt = $GLOBALS['pdo']->prepare("SELECT * FROM documents WHERE id = ? AND is_active = 1");
        $stmt->execute([$data['document_id']]);
        $document = $stmt->fetch();
        
        if (!$document) {
            throw new Exception('Document not found or inactive');
        }
        
        // Generate request number
        $request_number = generateRequestNumber();
        
        // Calculate total amount
        $quantity = $data['quantity'] ?? 1;
        $total_amount = $document['fee'] * $quantity;
        
        // Insert request
        $stmt = $GLOBALS['pdo']->prepare("
            INSERT INTO document_requests (
                request_number, student_id, document_id, purpose, 
                quantity, total_amount, status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())
        ");
        $stmt->execute([
            $request_number,
            $user['id'],
            $data['document_id'],
            $data['purpose'],
            $quantity,
            $total_amount
        ]);
        
        $request_id = $GLOBALS['pdo']->lastInsertId();
        
        // Add initial status log
        $stmt = $GLOBALS['pdo']->prepare("
            INSERT INTO request_status_logs (request_id, status, remarks, updated_by)
            VALUES (?, 'pending', 'Request submitted via API', ?)
        ");
        $stmt->execute([$request_id, $user['id']]);
        
        // Add notification
        addNotification(
            $user['id'],
            'Request Submitted via API',
            "Your document request #$request_number has been submitted successfully.",
            'info'
        );
        
        $GLOBALS['pdo']->commit();
        
        // Log API request
        logAPIRequest($user['id'], '/api/requests', 'POST', 201, microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']);
        
        http_response_code(201);
        echo json_encode([
            'success' => true,
            'message' => 'Request created successfully',
            'request_id' => $request_id,
            'request_number' => $request_number
        ]);
        
    } catch(Exception $e) {
        $GLOBALS['pdo']->rollBack();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function updateRequest($request_id, $user) {
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Check if user can update this request
    $stmt = $GLOBALS['pdo']->prepare("
        SELECT * FROM document_requests 
        WHERE id = ? AND (student_id = ? OR ? = 'admin')
    ");
    $stmt->execute([$request_id, $user['id'], $user['role']]);
    $request = $stmt->fetch();
    
    if (!$request) {
        http_response_code(404);
        echo json_encode(['error' => 'Request not found or access denied']);
        return;
    }
    
    // Students can only update pending requests
    if ($user['role'] != 'admin' && $request['status'] != 'pending') {
        http_response_code(403);
        echo json_encode(['error' => 'Only pending requests can be updated']);
        return;
    }
    
    $updates = [];
    $params = [];
    
    if (isset($data['purpose'])) {
        $updates[] = 'purpose = ?';
        $params[] = $data['purpose'];
    }
    
    if (isset($data['quantity'])) {
        $updates[] = 'quantity = ?';
        $params[] = $data['quantity'];
    }
    
    if (isset($data['status']) && $user['role'] == 'admin') {
        $updates[] = 'status = ?';
        $params[] = $data['status'];
        
        if ($data['status'] == 'ready') {
            $updates[] = 'estimated_release_date = DATE_ADD(NOW(), INTERVAL 7 DAY)';
        }
    }
    
    if (empty($updates)) {
        http_response_code(400);
        echo json_encode(['error' => 'No updates provided']);
        return;
    }
    
    $params[] = $request_id;
    
    $sql = "UPDATE document_requests SET " . implode(', ', $updates) . " WHERE id = ?";
    $stmt = $GLOBALS['pdo']->prepare($sql);
    $stmt->execute($params);
    
    echo json_encode(['success' => true, 'message' => 'Request updated']);
}

function deleteRequest($request_id, $user) {
    // Only admins can delete requests
    if ($user['role'] != 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    $stmt = $GLOBALS['pdo']->prepare("DELETE FROM document_requests WHERE id = ?");
    $stmt->execute([$request_id]);
    
    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'Request deleted']);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Request not found']);
    }
}

function handleUsers($method, $path_parts, $user) {
    // Only admins can access user endpoints
    if ($user['role'] != 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    $user_id = $path_parts[2] ?? null;
    
    switch($method) {
        case 'GET':
            if ($user_id) {
                getUser($user_id);
            } else {
                listUsers();
            }
            break;
        case 'POST':
            createUser();
            break;
        default:
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
    }
}

function getUser($user_id) {
    $stmt = $GLOBALS['pdo']->prepare("
        SELECT id, student_id, email, full_name, phone, course, year_level, role, is_active, created_at
        FROM users 
        WHERE id = ?
    ");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if ($user) {
        echo json_encode($user);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'User not found']);
    }
}

function listUsers() {
    $page = $_GET['page'] ?? 1;
    $limit = $_GET['limit'] ?? 20;
    $role = $_GET['role'] ?? '';
    $offset = ($page - 1) * $limit;
    
    $sql = "SELECT id, student_id, email, full_name, role, is_active, created_at FROM users WHERE 1=1";
    $params = [];
    
    if ($role) {
        $sql .= " AND role = ?";
        $params[] = $role;
    }
    
    $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    
    $stmt = $GLOBALS['pdo']->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
    
    // Get total count
    $count_sql = "SELECT COUNT(*) as total FROM users WHERE 1=1";
    $count_params = [];
    
    if ($role) {
        $count_sql .= " AND role = ?";
        $count_params[] = $role;
    }
    
    $stmt = $GLOBALS['pdo']->prepare($count_sql);
    $stmt->execute($count_params);
    $total = $stmt->fetch()['total'];
    
    echo json_encode([
        'data' => $users,
        'pagination' => [
            'page' => (int)$page,
            'limit' => (int)$limit,
            'total' => (int)$total,
            'pages' => ceil($total / $limit)
        ]
    ]);
}

function createUser() {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $required = ['student_id', 'email', 'full_name', 'role'];
    foreach ($required as $field) {
        if (!isset($data[$field]) || empty($data[$field])) {
            http_response_code(400);
            echo json_encode(['error' => "Missing required field: $field"]);
            return;
        }
    }
    
    // Check if email or student ID already exists
    $stmt = $GLOBALS['pdo']->prepare("
        SELECT id FROM users 
        WHERE email = ? OR student_id = ?
    ");
    $stmt->execute([$data['email'], $data['student_id']]);
    
    if ($stmt->fetch()) {
        http_response_code(409);
        echo json_encode(['error' => 'Email or Student ID already exists']);
        return;
    }
    
    // Generate random password
    $password = generateRandomPassword(12);
    $hashed_password = generatePasswordHash($password);
    
    try {
        $stmt = $GLOBALS['pdo']->prepare("
            INSERT INTO users (
                student_id, email, password, full_name, phone, course, year_level, role
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $data['student_id'],
            $data['email'],
            $hashed_password,
            $data['full_name'],
            $data['phone'] ?? null,
            $data['course'] ?? null,
            $data['year_level'] ?? null,
            $data['role']
        ]);
        
        $user_id = $GLOBALS['pdo']->lastInsertId();
        
        http_response_code(201);
        echo json_encode([
            'success' => true,
            'message' => 'User created successfully',
            'user_id' => $user_id,
            'password' => $password // Only returned in API response
        ]);
        
    } catch(Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function handleDocuments($method, $path_parts) {
    $document_id = $path_parts[2] ?? null;
    
    if ($method === 'GET') {
        if ($document_id) {
            getDocument($document_id);
        } else {
            listDocuments();
        }
    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
    }
}

function getDocument($document_id) {
    $stmt = $GLOBALS['pdo']->prepare("
        SELECT * FROM documents 
        WHERE id = ? AND is_active = 1
    ");
    $stmt->execute([$document_id]);
    $document = $stmt->fetch();
    
    if ($document) {
        echo json_encode($document);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Document not found']);
    }
}

function listDocuments() {
    $stmt = $GLOBALS['pdo']->query("
        SELECT id, name, description, fee, processing_days 
        FROM documents 
        WHERE is_active = 1 
        ORDER BY name
    ");
    $documents = $stmt->fetchAll();
    
    echo json_encode($documents);
}

function handleStatistics($method, $user) {
    if ($method !== 'GET') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }
    
    // Only admins can access statistics
    if ($user['role'] != 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    $type = $_GET['type'] ?? 'overview';
    
    switch($type) {
        case 'overview':
            getOverviewStats();
            break;
        case 'daily':
            getDailyStats();
            break;
        case 'monthly':
            getMonthlyStats();
            break;
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid statistics type']);
    }
}

function getOverviewStats() {
    $stats = getSystemStatistics();
    
    echo json_encode([
        'today' => $stats['today'],
        'weekly' => $stats['weekly'],
        'monthly' => $stats['monthly'],
        'overall' => $stats['overall']
    ]);
}

function getDailyStats() {
    $days = $_GET['days'] ?? 30;
    
    $stmt = $GLOBALS['pdo']->prepare("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as requests,
            SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released,
            SUM(total_amount) as revenue
        FROM document_requests
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
        GROUP BY DATE(created_at)
        ORDER BY date DESC
    ");
    $stmt->execute([$days]);
    $stats = $stmt->fetchAll();
    
    echo json_encode($stats);
}

function getMonthlyStats() {
    $months = $_GET['months'] ?? 12;
    
    $stmt = $GLOBALS['pdo']->prepare("
        SELECT 
            DATE_FORMAT(created_at, '%Y-%m') as month,
            COUNT(*) as requests,
            SUM(CASE WHEN status = 'released' THEN 1 ELSE 0 END) as released,
            SUM(total_amount) as revenue,
            COUNT(DISTINCT student_id) as unique_students
        FROM document_requests
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL ? MONTH)
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY month DESC
    ");
    $stmt->execute([$months]);
    $stats = $stmt->fetchAll();
    
    echo json_encode($stats);
}
?>