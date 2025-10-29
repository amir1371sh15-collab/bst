<?php // Ensure no characters before this line
header('Content-Type: application/json; charset=utf-8'); // Set header first
require_once __DIR__ . '/../config/init.php';

$response = ['success' => false, 'message' => 'درخواست نامعتبر.', 'new_receiver_id' => null, 'receiver_name' => null];

// Permission Check (Using warehouse transaction manage permission)
if (!has_permission('warehouse.transactions.manage')) {
    http_response_code(403);
    $response['message'] = 'شما مجوز افزودن تحویل گیرنده جدید را ندارید.';
    echo json_encode($response, JSON_UNESCAPED_UNICODE); exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    $response['message'] = 'فقط متد POST مجاز است.';
    echo json_encode($response, JSON_UNESCAPED_UNICODE); exit;
}

$receiver_name = trim($_POST['receiver_name'] ?? '');

if (empty($receiver_name)) {
    http_response_code(400);
    $response['message'] = 'نام تحویل گیرنده نمی‌تواند خالی باشد.';
    echo json_encode($response, JSON_UNESCAPED_UNICODE); exit;
}

try {
    // Attempt to insert the new receiver
    $result = insert_record($pdo, 'tbl_receivers', ['ReceiverName' => $receiver_name]);

    if ($result['success']) {
        $response['success'] = true;
        $response['message'] = 'تحویل گیرنده جدید با موفقیت اضافه شد.';
        $response['new_receiver_id'] = $result['id'];
        $response['receiver_name'] = $receiver_name;
    } else {
        // Check if it failed due to unique constraint
        if (strpos($result['message'], 'Duplicate entry') !== false || strpos($result['message'], 'ReceiverName_unique') !== false) {
             http_response_code(409); // Conflict
             $response['message'] = 'خطا: تحویل گیرنده‌ای با این نام از قبل وجود دارد.';
             // Optionally, find the existing ID and return it
             $existing = find_one_by_field($pdo, 'tbl_receivers', 'ReceiverName', $receiver_name);
             if ($existing) {
                 $response['existing_receiver_id'] = $existing['ReceiverID'];
             }
        } else {
             http_response_code(500); // Internal Server Error
             $response['message'] = $result['message'];
        }
    }

} catch (Exception $e) {
    error_log("API Add Receiver Error: " . $e->getMessage() . " | Input: " . print_r($_POST, true));
    $response['message'] = 'خطای سرور هنگام افزودن تحویل گیرنده: ' . $e->getMessage();
    http_response_code(500);
}

// Ensure no BOM character before output
if (ob_get_level() > 0) { ob_end_clean(); } // Clean output buffer if needed
echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>

