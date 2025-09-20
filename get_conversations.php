<?php
require 'db_config.php';

// --- SQL MODIFICADO ---
// Ahora usamos un LEFT JOIN para contar las órdenes (orders) de cada conversación (c).
$sql = "SELECT 
            c.sender_id, 
            c.sender_name, 
            c.sales_stage,
            c.last_message_from_user,
            (SELECT m.message_text FROM messages m WHERE m.conversation_id = c.id ORDER BY m.timestamp DESC LIMIT 1) as last_message,
            COUNT(o.id) as order_count
        FROM 
            conversations c
        LEFT JOIN 
            orders o ON c.id = o.conversation_id
        GROUP BY
            c.id
        ORDER BY 
            c.last_updated DESC";

$result = $conn->query($sql);
$conversations = [];

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $conversations[] = $row;
    }
}

echo json_encode($conversations);

$conn->close();
?>