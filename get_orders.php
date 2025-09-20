<?php
require 'db_config.php';

// Este script obtiene todas las órdenes, ordenadas por la más reciente primero.
$sql = "SELECT 
            id,
            order_number,
            total_amount,
            customer_name,
            created_at
        FROM 
            orders
        ORDER BY 
            created_at DESC";

$result = $conn->query($sql);
$orders = [];

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        // Formateamos la fecha para que sea más legible
        $row['created_at_formatted'] = date('d/m/Y h:i A', strtotime($row['created_at']));
        $orders[] = $row;
    }
}

echo json_encode($orders);
$conn->close();
?>