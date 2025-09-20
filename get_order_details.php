<?php
require 'db_config.php';

$order_id = $_GET['order_id'] ?? null;

if (!$order_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Falta el ID de la orden.']);
    exit;
}

// Obtenemos los productos (items) de la orden específica
$sql = "SELECT 
            product_name,
            quantity,
            price_at_sale
        FROM 
            order_items
        WHERE 
            order_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $order_id);
$stmt->execute();
$result = $stmt->get_result();
$order_items = [];

if ($result) {
    while($row = $result->fetch_assoc()) {
        $order_items[] = $row;
    }
}

echo json_encode($order_items);
$stmt->close();
$conn->close();
?>