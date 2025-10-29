<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/init.php';

$response = ['success' => false, 'data' => null, 'message' => ''];

if (!has_permission('warehouse.view')) {
    http_response_code(403);
    $response['message'] = 'شما مجوز مشاهده این گزارش را ندارید.';
    echo json_encode($response, JSON_UNESCAPED_UNICODE); exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    $response['message'] = 'فقط متد GET مجاز است.';
    echo json_encode($response, JSON_UNESCAPED_UNICODE); exit;
}

try {
    $family_id = filter_input(INPUT_GET, 'family_id', FILTER_VALIDATE_INT);
    $part_id = filter_input(INPUT_GET, 'part_id', FILTER_VALIDATE_INT) ?: null;

    if (!$family_id) {
        throw new Exception('خانواده قطعه الزامی است.');
    }

    $warehouse_station_ids = [8, 9, 11];
    $warehouse_station_placeholders = implode(',', $warehouse_station_ids);

    $sql = "
        SELECT
            t.PartID,
            p.PartName,
            p.PartCode,
            t.StatusAfterID, /* Group by ID */
            ps.StatusName,   /* Select Status Name */
            COALESCE(SUM(
                CASE
                    WHEN t.ToStationID IN ($warehouse_station_placeholders) THEN t.NetWeightKG
                    WHEN t.FromStationID IN ($warehouse_station_placeholders) THEN -t.NetWeightKG
                    ELSE 0
                END
            ), 0) as CurrentBalanceKG
        FROM tbl_stock_transactions t
        JOIN tbl_parts p ON t.PartID = p.PartID
        LEFT JOIN tbl_part_statuses ps ON t.StatusAfterID = ps.StatusID /* Join for Status Name */
        WHERE p.FamilyID = :family_id
          AND t.TransactionDate <= NOW() -- Calculate up to current time
    ";
    $params = [':family_id' => $family_id];

    if ($part_id) {
        $part_check = find_by_id($pdo, 'tbl_parts', $part_id, 'PartID');
        if (!$part_check || $part_check['FamilyID'] != $family_id) {
            throw new Exception('قطعه انتخاب شده معتبر نیست یا به این خانواده تعلق ندارد.');
        }
        $sql .= " AND t.PartID = :part_id ";
        $params[':part_id'] = $part_id;
    }

    $sql .= " GROUP BY t.PartID, p.PartName, p.PartCode, t.StatusAfterID, ps.StatusName "; // Group by ID and Name
    $sql .= " ORDER BY p.PartName, ps.StatusName "; // Order by Status Name

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $inventory_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Add display name for NULL status
    foreach($inventory_data as &$item) {
        if ($item['StatusAfterID'] === null && $item['StatusName'] === null) {
            $item['StatusName'] = '-- بدون وضعیت --';
        }
    }
    unset($item);

    // Keep all results, including zero balances, for potential snapshotting
    // Filtering zero balances is now done in the frontend JS

    $response['success'] = true;
    $response['data'] = array_values($inventory_data); // Re-index array
    $response['message'] = 'موجودی فعلی با موفقیت محاسبه شد.';

} catch (Exception $e) {
    error_log("API Get Current Inventory Error: " . $e->getMessage() . " | Input: " . print_r($_GET, true));
    $response['message'] = 'خطای سرور: ' . $e->getMessage();
    http_response_code(500);
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>

